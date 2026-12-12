<?php

declare(strict_types=1);

namespace Duyler\Yaml\Internal\Composer;

use Duyler\Yaml\Exception\AnchorNotFoundException;
use Duyler\Yaml\Exception\DepthLimitExceededException;
use Duyler\Yaml\Exception\DuplicateKeyException;
use Duyler\Yaml\Exception\HandlerResultLimitExceededException;
use Duyler\Yaml\Exception\InvalidKeyTypeException;
use Duyler\Yaml\Exception\InvalidTagValueException;
use Duyler\Yaml\Exception\MergeSourceException;
use Duyler\Yaml\Exception\SyntaxException;
use Duyler\Yaml\Contract\TagHandlerInterface;
use Duyler\Yaml\Internal\Node\AliasNode;
use Duyler\Yaml\Internal\Node\DocumentNode;
use Duyler\Yaml\Internal\Node\MappingNode;
use Duyler\Yaml\Internal\Node\Node;
use Duyler\Yaml\Internal\Node\ScalarNode;
use Duyler\Yaml\Internal\Node\SequenceNode;
use Duyler\Yaml\Internal\Scanner\Position;
use Duyler\Yaml\Internal\Scanner\ScalarStyle;
use Duyler\Yaml\Internal\Parser\ParseContext;
use Duyler\Yaml\TaggedValue;

use function array_key_exists;
use function is_array;
use function is_bool;
use function is_float;
use function max;
use function sprintf;
use function str_starts_with;
use function in_array;

final class Composer
{
    private const int MAX_HANDLER_RESULT_VISITS = 1_048_576;

    private int $maxDepth = 256;
    private int $composeDepth = 0;
    private int $mergeDepth = 0;
    private int $mergeDepthFrontier = 0;
    private int $handlerResultVisits = 0;
    /** @var array<string, array{value: mixed, height: int}> */
    private array $composedAnchorValues = [];
    /** @var array<string, array{value: array<array-key, mixed>, entryHeights: array<array-key, int>, height: int, unfold: int}> */
    private array $mergeComposedAnchorValues = [];

    public function __construct(
        private readonly ScalarResolver $scalarResolver,
        private readonly AnchorRegistry $anchorRegistry,
        private readonly BuiltinTagResolver $builtinTagResolver = new BuiltinTagResolver(),
        /** @var array<string, TagHandlerInterface> */
        private readonly array $tagHandlers = [],
    ) {}

    public function compose(DocumentNode $document, ParseContext $context): mixed
    {
        $this->anchorRegistry->reset($context->limits->maxAliases);
        $this->composedAnchorValues = [];
        $this->mergeComposedAnchorValues = [];
        $this->maxDepth = $context->limits->maxDepth;
        $this->composeDepth = 0;
        $this->mergeDepth = 0;
        $this->mergeDepthFrontier = 0;

        return $this->composeNode($document->root, $context->file)['value'];
    }

    /**
     * @return array{value: mixed, height: int}
     */
    private function composeNode(Node $node, ?string $file, bool $registerAnchor = true): array
    {
        $this->composeDepth++;
        if ($this->composeDepth > $this->maxDepth) {
            throw new DepthLimitExceededException(
                message: 'Maximum node depth exceeded',
                lineNumber: $node->position->line,
                column: $node->position->column,
            );
        }
        try {
            return $this->composeNodeInner($node, $file, $registerAnchor);
        } finally {
            $this->composeDepth--;
        }
    }

    /**
     * @return array{value: mixed, height: int}
     */
    private function composeNodeInner(Node $node, ?string $file, bool $registerAnchor): array
    {
        $anchor = $this->ownAnchor($node);
        $tag = $this->ownTag($node);
        if ($registerAnchor && null !== $anchor) {
            $this->anchorRegistry->register($anchor, $node);
        }
        if ($node instanceof AliasNode) {
            return $this->resolveAlias($node, $file);
        }
        if ($node instanceof SequenceNode) {
            $items = [];
            $itemHeights = [];
            foreach ($node->items as $item) {
                $composedItem = $this->composeNode($item, $file);
                /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $itemValue */
                $itemValue = $composedItem['value'];
                $items[] = $itemValue;
                $itemHeights[] = $composedItem['height'];
            }
            $value = $items;
            $height = 1 + ([] === $itemHeights ? 0 : max($itemHeights));
        } elseif ($node instanceof MappingNode) {
            $composed = $this->composeMapping($node, $file);
            $value = $composed['value'];
            $height = $composed['height'];
        } elseif ($node instanceof ScalarNode) {
            $value = $this->resolveScalar($node, $file);
            $height = 1;
        } else {
            throw new SyntaxException(
                message: 'Unknown node type',
                lineNumber: $node->position->line,
                column: $node->position->column,
            );
        }
        if (null !== $tag) {
            $composed = $this->applyTag($tag, $node, $value, $height);
            /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $value */
            $value = $composed['value'];
            $height = $composed['height'];
        }
        if (null !== $anchor) {
            $this->anchorRegistry->complete($anchor);
        }

        return ['value' => $value, 'height' => $height];
    }

    private function ownTag(Node $node): ?string
    {
        if ($node instanceof ScalarNode || $node instanceof SequenceNode || $node instanceof MappingNode) {
            return $node->tag;
        }

        return null;
    }

    /**
     * @param string|bool|int|float|null|array<array-key, mixed> $value
     * @return array{value: mixed, height: int}
     */
    private function applyTag(string $tag, Node $node, string|bool|int|float|array|null $value, int $height): array
    {
        if (str_starts_with($tag, '!')) {
            return $this->applyLocalTag($tag, $value, $height, $node->position);
        }

        return $this->applyBuiltinTag($tag, $value, $node->position, $height);
    }

    /**
     * @param string|bool|int|float|null|array<array-key, mixed> $value
     * @return array{value: mixed, height: int}
     */
    private function applyLocalTag(string $tag, string|bool|int|float|array|null $value, int $height, Position $position): array
    {
        $handler = $this->tagHandlers[$tag] ?? null;
        if (null === $handler) {
            return ['value' => new TaggedValue(tag: $tag, value: $value), 'height' => $height];
        }
        /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $handlerResult */
        $handlerResult = $handler->resolve(new TaggedValue(tag: $tag, value: $value));
        $this->handlerResultVisits = 0;

        return [
            'value' => $handlerResult,
            'height' => $this->heightOfHandlerResult($handlerResult, $tag, $position),
        ];
    }

    /**
     * @param string|bool|int|float|null|array<array-key, mixed> $value
     * @return array{value: string|bool|int|float|null|array<array-key, mixed>, height: int}
     */
    private function applyBuiltinTag(string $tag, string|bool|int|float|array|null $value, Position $position, int $height): array
    {
        if ('tag:yaml.org,2002:seq' === $tag || 'tag:yaml.org,2002:map' === $tag) {
            return ['value' => $this->asCollection($tag, $value, $position), 'height' => $height];
        }
        if ('tag:yaml.org,2002:merge' === $tag) {
            throw new InvalidTagValueException(
                message: 'The "!!merge" tag is only valid on the "<<" key',
                lineNumber: $position->line,
                column: $position->column,
            );
        }
        if (is_array($value)) {
            if (in_array($tag, [
                'tag:yaml.org,2002:null',
                'tag:yaml.org,2002:bool',
                'tag:yaml.org,2002:int',
                'tag:yaml.org,2002:float',
                'tag:yaml.org,2002:str',
                'tag:yaml.org,2002:binary',
            ], true)) {
                throw new InvalidTagValueException(
                    message: sprintf('The "%s" tag requires a scalar value', $tag),
                    lineNumber: $position->line,
                    column: $position->column,
                );
            }

            return ['value' => $this->builtinTagResolver->resolve($tag, null, $position), 'height' => $height];
        }

        return ['value' => $this->builtinTagResolver->resolve($tag, $value, $position), 'height' => $height];
    }

    /**
     * @param string|bool|int|float|null|array<array-key, mixed> $value
     * @return array<array-key, mixed>
     */
    private function asCollection(string $tag, string|bool|int|float|array|null $value, Position $position): array
    {
        if (!is_array($value)) {
            throw new InvalidTagValueException(
                message: sprintf('The "%s" tag requires a collection value', $tag),
                lineNumber: $position->line,
                column: $position->column,
            );
        }

        return $value;
    }

    /** @return string|bool|int|float|null */
    private function resolveScalar(ScalarNode $node, ?string $file): string|bool|int|float|null
    {
        return $this->scalarResolver->resolve(
            $node->style,
            $node->raw,
            ScalarIndicators::fromNode($node),
            $node->position,
        );
    }

    /**
     * @return array{value: array<array-key, mixed>, height: int, entryHeights: array<array-key, int>}
     */
    private function composeMapping(MappingNode $node, ?string $file): array
    {
        $explicit = [];
        $entryHeights = [];
        $mergeValueNodes = [];
        foreach ($node->entries as $entry) {
            if ($entry->key instanceof ScalarNode
                && 'tag:yaml.org,2002:merge' === $entry->key->tag
                && !$this->isMergeKey($entry->key)) {
                throw new SyntaxException(
                    message: 'The "!!merge" tag is only valid on the "<<" key',
                    lineNumber: $entry->key->position->line,
                    column: $entry->key->position->column,
                );
            }
            if ($this->isMergeKey($entry->key)) {
                if ([] !== $mergeValueNodes) {
                    throw new DuplicateKeyException(
                        message: 'Duplicate mapping key',
                        lineNumber: $entry->key->position->line,
                        column: $entry->key->position->column,
                    );
                }
                $mergeValueNodes[] = $entry->value;
                continue;
            }
            $key = $this->phpArrayKey($entry->key, $file);
            if (array_key_exists($key, $explicit)) {
                throw new DuplicateKeyException(
                    message: 'Duplicate mapping key',
                    lineNumber: $entry->key->position->line,
                    column: $entry->key->position->column,
                );
            }
            $composed = $this->composeNode($entry->value, $file);
            /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $entryValue */
            $entryValue = $composed['value'];
            $explicit[$key] = $entryValue;
            $entryHeights[$key] = $composed['height'];
        }
        if ([] === $mergeValueNodes) {
            $height = 1 + ([] === $entryHeights ? 0 : max($entryHeights));

            return ['value' => $explicit, 'height' => $height, 'entryHeights' => $entryHeights];
        }

        return $this->mergeSourcesOver($explicit, $entryHeights, $mergeValueNodes, $node->position, $file);
    }

    private function isMergeKey(Node $keyNode): bool
    {
        return $keyNode instanceof ScalarNode
            && ScalarStyle::Plain === $keyNode->style
            && '<<' === $keyNode->raw
            && (null === $keyNode->tag || 'tag:yaml.org,2002:merge' === $keyNode->tag);
    }

    /**
     * @param array<array-key, mixed> $explicit
     * @param array<array-key, int> $entryHeights
     * @param list<Node> $mergeValueNodes
     * @return array{value: array<array-key, mixed>, height: int, entryHeights: array<array-key, int>}
     */
    private function mergeSourcesOver(array $explicit, array $entryHeights, array $mergeValueNodes, Position $position, ?string $file): array
    {
        $combined = [];
        $combinedEntryHeights = [];
        foreach ($mergeValueNodes as $mergeValueNode) {
            $source = $this->mergeSourceEntries($mergeValueNode, $file);
            if ([] === $combined) {
                $combined = $source['value'];
                $combinedEntryHeights = $source['entryHeights'];
                continue;
            }
            /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $value */
            foreach ($source['value'] as $key => $value) {
                if (!array_key_exists($key, $combined)) {
                    $combined[$key] = $value;
                    $combinedEntryHeights[$key] = $source['entryHeights'][$key];
                }
            }
        }
        /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $value */
        foreach ($explicit as $key => $value) {
            $combined[$key] = $value;
            $combinedEntryHeights[$key] = $entryHeights[$key];
        }
        $height = 1 + ([] === $combinedEntryHeights ? 0 : max($combinedEntryHeights));
        if ($height > $this->maxDepth) {
            throw new DepthLimitExceededException(
                message: 'Maximum node depth exceeded',
                lineNumber: $position->line,
                column: $position->column,
            );
        }

        return ['value' => $combined, 'height' => $height, 'entryHeights' => $combinedEntryHeights];
    }

    /**
     * @return array{value: array<array-key, mixed>, entryHeights: array<array-key, int>}
     */
    private function mergeSourceEntries(Node $source, ?string $file): array
    {
        $this->mergeDepth++;
        if ($this->mergeDepth > $this->mergeDepthFrontier) {
            $this->mergeDepthFrontier = $this->mergeDepth;
        }
        if ($this->mergeDepth > $this->maxDepth) {
            throw new DepthLimitExceededException(
                message: 'Maximum merge unfolding depth exceeded',
                lineNumber: $source->position->line,
                column: $source->position->column,
            );
        }
        try {
            return $this->mergeSourceEntriesInner($source, $file);
        } finally {
            $this->mergeDepth--;
        }
    }

    /**
     * @return array{value: array<array-key, mixed>, entryHeights: array<array-key, int>}
     */
    private function mergeSourceEntriesInner(Node $source, ?string $file): array
    {
        if ($source instanceof AliasNode) {
            $resolvedNode = $this->anchorRegistry->resolve($source->name, $source->position);
            if (!$resolvedNode instanceof MappingNode) {
                throw new MergeSourceException(
                    message: 'Merge source must be a mapping',
                    lineNumber: $source->position->line,
                    column: $source->position->column,
                );
            }

            return $this->composeMergeSource($source->name, $resolvedNode, $source->position, $file);
        }
        if ($source instanceof SequenceNode) {
            $combinedValues = [];
            $combinedHeights = [];
            $mergedAnchors = [];
            foreach ($source->items as $item) {
                if (!$item instanceof AliasNode) {
                    throw new MergeSourceException(
                        message: 'Merge source list must contain only aliases',
                        lineNumber: $item->position->line,
                        column: $item->position->column,
                    );
                }
                $resolvedNode = $this->anchorRegistry->resolve($item->name, $item->position);
                if (!$resolvedNode instanceof MappingNode) {
                    throw new MergeSourceException(
                        message: 'Merge source must be a mapping',
                        lineNumber: $item->position->line,
                        column: $item->position->column,
                    );
                }
                $composed = $this->composeMergeSource($item->name, $resolvedNode, $item->position, $file);
                if (array_key_exists($item->name, $mergedAnchors)) {
                    continue;
                }
                $mergedAnchors[$item->name] = true;
                if ([] === $combinedValues) {
                    $combinedValues = $composed['value'];
                    $combinedHeights = $composed['entryHeights'];
                    continue;
                }
                /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $value */
                foreach ($composed['value'] as $key => $value) {
                    if (!array_key_exists($key, $combinedValues)) {
                        $combinedValues[$key] = $value;
                        $combinedHeights[$key] = $composed['entryHeights'][$key];
                    }
                }
            }

            return ['value' => $combinedValues, 'entryHeights' => $combinedHeights];
        }

        throw new MergeSourceException(
            message: 'Merge source must be an alias or a list of aliases',
            lineNumber: $source->position->line,
            column: $source->position->column,
        );
    }

    /**
     * @return array{value: array<array-key, mixed>, entryHeights: array<array-key, int>}
     */
    private function composeMergeSource(string $anchor, MappingNode $node, Position $position, ?string $file): array
    {
        if (array_key_exists($anchor, $this->mergeComposedAnchorValues)) {
            $cached = $this->mergeComposedAnchorValues[$anchor];
            if ($this->mergeDepth + $cached['unfold'] > $this->maxDepth) {
                throw new DepthLimitExceededException(
                    message: 'Maximum merge unfolding depth exceeded',
                    lineNumber: $position->line,
                    column: $position->column,
                );
            }
            if ($this->composeDepth + $cached['height'] - 1 > $this->maxDepth) {
                throw new DepthLimitExceededException(
                    message: 'Maximum node depth exceeded',
                    lineNumber: $position->line,
                    column: $position->column,
                );
            }
            if ($this->mergeDepth + $cached['unfold'] > $this->mergeDepthFrontier) {
                $this->mergeDepthFrontier = $this->mergeDepth + $cached['unfold'];
            }

            return ['value' => $cached['value'], 'entryHeights' => $cached['entryHeights']];
        }
        $frontierBefore = $this->mergeDepthFrontier;
        $this->mergeDepthFrontier = $this->mergeDepth;
        $composed = $this->composeMapping($node, $file);
        $unfold = $this->mergeDepthFrontier - $this->mergeDepth;
        if ($this->mergeDepthFrontier < $frontierBefore) {
            $this->mergeDepthFrontier = $frontierBefore;
        }
        $this->mergeComposedAnchorValues[$anchor] = [
            'value' => $composed['value'],
            'entryHeights' => $composed['entryHeights'],
            'height' => $composed['height'],
            'unfold' => $unfold,
        ];

        return ['value' => $composed['value'], 'entryHeights' => $composed['entryHeights']];
    }

    private function phpArrayKey(Node $keyNode, ?string $file): int|string
    {
        if ($keyNode instanceof AliasNode) {
            throw new InvalidKeyTypeException(
                message: 'Mapping key cannot be an alias',
                lineNumber: $keyNode->position->line,
                column: $keyNode->position->column,
            );
        }
        $composed = $this->composeNode($keyNode, $file);
        /** @var string|bool|int|float|null|array<array-key, mixed>|TaggedValue $key */
        $key = $composed['value'];
        if ($key instanceof TaggedValue) {
            throw new InvalidKeyTypeException(
                message: 'Mapping key cannot be a tagged value',
                lineNumber: $keyNode->position->line,
                column: $keyNode->position->column,
            );
        }
        if (is_array($key)) {
            throw new SyntaxException(
                message: 'Mapping keys must be scalar values',
                lineNumber: $keyNode->position->line,
                column: $keyNode->position->column,
            );
        }
        if (is_bool($key)) {
            return (int) $key;
        }
        if (null === $key) {
            return '';
        }
        if (is_float($key)) {
            return (int) $key;
        }

        return $key;
    }

    /**
     * @return array{value: mixed, height: int}
     */
    private function resolveAlias(AliasNode $node, ?string $file): array
    {
        if (!$this->anchorRegistry->has($node->name)) {
            throw new AnchorNotFoundException(
                message: 'Unknown anchor "' . $node->name . '"',
                lineNumber: $node->position->line,
                column: $node->position->column,
            );
        }

        $resolved = $this->anchorRegistry->resolve($node->name, $node->position);
        if (array_key_exists($node->name, $this->composedAnchorValues)) {
            $cached = $this->composedAnchorValues[$node->name];
            if ($this->composeDepth + $cached['height'] > $this->maxDepth) {
                throw new DepthLimitExceededException(
                    message: 'Maximum node depth exceeded',
                    lineNumber: $node->position->line,
                    column: $node->position->column,
                );
            }

            return $cached;
        }
        $composed = $this->composeNode($resolved, $file, registerAnchor: false);
        $this->composedAnchorValues[$node->name] = $composed;

        return $composed;
    }

    private function heightOfHandlerResult(mixed $value, string $tag, Position $position): int
    {
        if (++$this->handlerResultVisits > self::MAX_HANDLER_RESULT_VISITS) {
            throw new HandlerResultLimitExceededException(
                sprintf(
                    'The "%s" tag handler result exceeds the traversal limit of %d nodes',
                    $tag,
                    self::MAX_HANDLER_RESULT_VISITS,
                ),
                $position->line,
                $position->column,
            );
        }
        if (is_array($value)) {
            $maxChildHeight = 0;
            /** @var null|bool|int|float|string|array<array-key, mixed>|TaggedValue $child */
            foreach ($value as $child) {
                $childHeight = $this->heightOfHandlerResult($child, $tag, $position);
                if ($childHeight > $maxChildHeight) {
                    $maxChildHeight = $childHeight;
                }
            }

            return 1 + $maxChildHeight;
        }
        if ($value instanceof TaggedValue) {
            return $this->heightOfHandlerResult($value->value, $tag, $position);
        }

        return 1;
    }

    private function ownAnchor(Node $node): ?string
    {
        if ($node instanceof ScalarNode || $node instanceof SequenceNode || $node instanceof MappingNode) {
            return $node->anchor;
        }

        return null;
    }
}
