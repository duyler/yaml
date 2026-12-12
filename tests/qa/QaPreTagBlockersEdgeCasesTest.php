<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Qa;

use Duyler\Yaml\Contract\TagHandlerInterface;
use Duyler\Yaml\Exception\DepthLimitExceededException;
use Duyler\Yaml\ParseConfig;
use Duyler\Yaml\TaggedValue;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function is_array;

final class QaPreTagBlockersEdgeCasesTest extends TestCase
{
    #[Test]
    public function handler_visit_budget_resets_per_tag_application(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return array_fill(0, 550_000, 0);
            }
        };
        $config = new ParseConfig(tagHandlers: ['!half' => $handler]);

        $result = Yaml::parse("a: !half 0\nb: !half 0", $config);

        self::assertCount(550_000, $result['a']);
        self::assertCount(550_000, $result['b']);
    }

    #[Test]
    public function merge_height_guard_bounds_are_exact_for_handler_result_depth(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                $depth = (int) $value->value;
                $deep = 0;
                for ($i = 0; $i < $depth; $i++) {
                    $deep = [$deep];
                }

                return new TaggedValue('!w', $deep);
            }
        };
        $config = new ParseConfig(tagHandlers: ['!wrap' => $handler]);
        $atLimit = "a: &a {x: !wrap 254}\nend: {<<: *a}";
        $overLimit = "a: &a {x: !wrap 255}\nend: {<<: *a}";

        $result = Yaml::parse($atLimit, $config);

        $tagged = $result['end']['x'];
        self::assertInstanceOf(TaggedValue::class, $tagged);
        self::assertSame('!w', $tagged->tag);
        $cursor = $tagged->value;
        $depth = 0;
        while (is_array($cursor)) {
            $cursor = $cursor[0];
            $depth++;
        }
        self::assertSame(254, $depth);
        self::assertSame(0, $cursor);

        $this->expectException(DepthLimitExceededException::class);

        try {
            Yaml::parse($overLimit, $config);
            self::fail(DepthLimitExceededException::class . ' expected');
        } catch (DepthLimitExceededException $exception) {
            self::assertSame('2:6: Maximum node depth exceeded', $exception->getMessage());

            throw $exception;
        }
    }
}
