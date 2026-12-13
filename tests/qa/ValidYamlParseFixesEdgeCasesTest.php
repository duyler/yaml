<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Qa;

use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValidYamlParseFixesEdgeCasesTest extends TestCase
{
    #[Test]
    #[DataProvider('compact_collection_edge_inputs')]
    public function parses_compact_collection_edge_input(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function compact_collection_edge_inputs(): array
    {
        return [
            'compact_sequence_mixed_with_plain_entry' => [
                "- - a\n- b",
                [['a'], 'b'],
            ],
            'plain_entry_after_compact_mapping_entry' => [
                "- k: v\n- x",
                [['k' => 'v'], 'x'],
            ],
            'extra_key_continues_compact_mapping' => [
                "- k: v\n  extra: 1",
                [['k' => 'v', 'extra' => 1]],
            ],
            'quadruple_compact_sequence_chain' => [
                '- - - - a',
                [[[['a']]]],
            ],
            'compact_mapping_with_flow_sequence_value' => [
                '- k: [a, b]',
                [['k' => ['a', 'b']]],
            ],
            'compact_mapping_with_flow_mapping_value' => [
                '- k: {x: 1}',
                [['k' => ['x' => 1]]],
            ],
            'compact_mapping_with_double_quoted_indicator_value' => [
                '- k: "v & w"',
                [['k' => 'v & w']],
            ],
            'indicator_char_in_compact_mapping_value' => [
                '- k: v*w',
                [['k' => 'v*w']],
            ],
            'indicator_char_in_compact_mapping_key' => [
                '- k*w: v',
                [['k*w' => 'v']],
            ],
        ];
    }
}
