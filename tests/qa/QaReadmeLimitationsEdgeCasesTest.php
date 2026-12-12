<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Qa;

use Duyler\Yaml\Contract\TagHandlerInterface;
use Duyler\Yaml\Exception\InvalidEncodingException;
use Duyler\Yaml\Exception\InvalidTagValueException;
use Duyler\Yaml\ParseConfig;
use Duyler\Yaml\TaggedValue;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

final class QaReadmeLimitationsEdgeCasesTest extends TestCase
{
    #[Test]
    public function binary_tag_returns_raw_invalid_utf8_byte(): void
    {
        self::assertSame("\x80", Yaml::parse('!!binary gA=='));
    }

    #[Test]
    public function attributes_on_key_line_alias_returns_mapping(): void
    {
        self::assertSame(
            ['top1' => ['key1' => 'one'], 'use' => ['key1' => 'one']],
            Yaml::parse("top1: &node1\n  &k1 key1: one\nuse: *k1"),
        );
    }

    #[Test]
    #[DataProvider('empty_line_separated_properties_inputs')]
    public function properties_separated_by_empty_lines_apply_silently(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function empty_line_separated_properties_inputs(): array
    {
        return [
            'mapping_value' => ["foo: !!str\n\n  bar", ['foo' => 'bar']],
            'document_root' => ["!!str\n\nbar", 'bar'],
        ];
    }

    #[Test]
    public function own_line_scalar_builtin_tag_before_mapping_keeps_string_key(): void
    {
        self::assertSame(['true' => 'x'], Yaml::parse("!!str\ntrue: x"));
    }

    #[Test]
    public function value_position_scalar_builtin_tag_on_mapping_throws(): void
    {
        $this->expectException(InvalidTagValueException::class);

        try {
            Yaml::parse("x:\n  !!str\n  b: 1");
            self::fail(InvalidTagValueException::class . ' expected');
        } catch (InvalidTagValueException $exception) {
            self::assertSame('3:3: The "tag:yaml.org,2002:str" tag requires a scalar value', $exception->getMessage());

            throw $exception;
        }
    }

    #[Test]
    public function attributes_before_alias_are_dropped(): void
    {
        self::assertSame(['a' => 1, 'b' => 1], Yaml::parse("a: &x 1\nb: !!str *x"));
    }

    #[Test]
    public function escaped_slash_in_double_quoted_scalar_decodes_to_slash(): void
    {
        self::assertSame(['a' => '/'], Yaml::parse('a: "\/"'));
    }

    #[Test]
    public function out_of_range_int_literal_falls_back_to_string(): void
    {
        self::assertSame(['n' => '99999999999999999999'], Yaml::parse('n: 99999999999999999999'));
    }

    #[Test]
    public function verbatim_tag_handler_key_matches_literal_form(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return $value->value * 2;
            }
        };

        self::assertSame(
            42,
            Yaml::parse('!<tag:foo> 21', new ParseConfig(tagHandlers: ['!<tag:foo>' => $handler])),
        );
    }

    #[Test]
    public function tag_handler_result_is_shared_between_alias_expansions(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return new stdClass();
            }
        };
        $config = new ParseConfig(tagHandlers: ['!obj' => $handler]);

        $result = Yaml::parse("a: &x !obj 1\nb: *x\nc: *x", $config);

        self::assertSame($result['b'], $result['c']);
        self::assertNotSame($result['a'], $result['b']);
    }

    #[Test]
    public function merge_source_anchor_top_level_tag_is_not_applied_to_merged_view(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return ['handled' => true];
            }
        };
        $config = new ParseConfig(tagHandlers: ['!m' => $handler]);

        $result = Yaml::parse("a: &x !m {k: 1}\nm:\n  <<: *x", $config);

        self::assertSame(['handled' => true], $result['a']);
        self::assertSame(['k' => 1], $result['m']);
    }

    #[Test]
    public function cr_only_invalid_utf8_reports_line_one_with_byte_column_from_file_start(): void
    {
        $this->expectException(InvalidEncodingException::class);

        try {
            Yaml::parse("a: 1\rb: \xFF");
            self::fail(InvalidEncodingException::class . ' expected');
        } catch (InvalidEncodingException $exception) {
            self::assertSame('1:9: Invalid UTF-8 input', $exception->getMessage());

            throw $exception;
        }
    }

    #[Test]
    public function lf_input_invalid_utf8_reports_logical_line_and_column(): void
    {
        $this->expectException(InvalidEncodingException::class);

        try {
            Yaml::parse("a: 1\nb: \xFF");
            self::fail(InvalidEncodingException::class . ' expected');
        } catch (InvalidEncodingException $exception) {
            self::assertSame('2:4: Invalid UTF-8 input', $exception->getMessage());

            throw $exception;
        }
    }
}
