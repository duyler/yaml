<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Functional;

use Duyler\Yaml\Exception\AnchorNotFoundException;
use Duyler\Yaml\Exception\SyntaxException;
use Duyler\Yaml\Exception\UnsupportedFeatureException;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function file_exists;
use function file_put_contents;
use function str_replace;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

class YamlCrlfLineBreaksTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/duyler-yaml-' . uniqid() . '.yaml';
    }

    protected function tearDown(): void
    {
        if (file_exists($this->path)) {
            unlink($this->path);
        }
    }

    #[Test]
    #[DataProvider('surfaces')]
    public function parses_crlf_surface(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function surfaces(): array
    {
        return [
            'nested_mapping_crlf' => ["a:\r\n  b: 1\r\n", ['a' => ['b' => 1]]],
            'nested_sequence_crlf' => ["a:\r\n  - 1\r\n", ['a' => [1]]],
            'doc_start_crlf' => ["---\r\na: 1\r\n", ['a' => 1]],
            'directive_crlf' => ["%YAML 1.2\r\n---\r\na: 1\r\n", ['a' => 1]],
            'doc_end_crlf' => ["a: 1\r\n...\r\n", ['a' => 1]],
            'doc_start_end_crlf' => ["---\r\n...\r\n", null],
            'literal_header_crlf' => ["a: |\r\n  x\r\n", ['a' => "x\n"]],
            'folded_header_crlf' => ["a: >\r\n  x\r\n", ['a' => "x\n"]],
            'flow_sequence_crlf' => ["a: [1,\r\n 2]", ['a' => [1, 2]]],
            'flow_mapping_crlf' => ["a: {b: 1}\r\n", ['a' => ['b' => 1]]],
            'single_quoted_tail_crlf' => ["a: 'x'\r\n", ['a' => 'x']],
            'double_quoted_tail_crlf' => ["a: \"x\"\r\n", ['a' => 'x']],
            'anchor_alias_crlf' => ["a: &x 1\r\nb: *x\r\n", ['a' => 1, 'b' => 1]],
        ];
    }

    #[Test]
    #[DataProvider('block_scalars')]
    public function parses_block_scalar_with_line_breaks(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function block_scalars(): array
    {
        return [
            'literal_mixed_breaks' => ["a: |\n  x\r\n  y", ['a' => "x\ny\n"]],
            'r_cr7_literal_cr_separator' => ["a: |\n  x\r  y", ['a' => "x\ny\n"]],
            'r_cr7_literal_cr_dedent_value' => ["a: |\n  x\ry: 2", ['a' => "x\n", 'y' => 2]],
            'keep_chomp_double_break_crlf' => ["a: |+\r\n  x\r\r\n  y\r\n", ['a' => "x\n\ny\n"]],
            'folded_strip_crlf' => ["a: >-\r\n  x\r\n\r\n  y\r\n", ['a' => "x\ny"]],
        ];
    }

    #[Test]
    public function r_cr7_literal_cr_dedent_throws(): void
    {
        $this->expectException(SyntaxException::class);

        try {
            Yaml::parse("a: |\n  x\ry");
            self::fail(SyntaxException::class . ' expected');
        } catch (SyntaxException $exception) {
            self::assertSame('3:1: Unexpected content after document root node', $exception->getMessage());
            self::assertSame(3, $exception->lineNumber);
            self::assertSame(1, $exception->column);

            throw $exception;
        }
    }

    #[Test]
    #[DataProvider('single_cr')]
    public function parses_single_cr_as_line_break(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function single_cr(): array
    {
        return [
            'single_cr_as_break' => ["a: 1\rb: 2", ['a' => 1, 'b' => 2]],
            'cr_at_eof' => ["a: 1\r", ['a' => 1]],
            'leading_cr' => ["\ra: 1", ['a' => 1]],
            'lf_cr_mix' => ["a: 1\n\rb: 2", ['a' => 1, 'b' => 2]],
            'cr_cr_double_break' => ["a: 1\r\rb: 2", ['a' => 1, 'b' => 2]],
        ];
    }

    #[Test]
    #[DataProvider('printable_unicode_guards')]
    public function keeps_printable_unicode_intact(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function printable_unicode_guards(): array
    {
        return [
            'nel_is_not_a_break' => ["a: x\u{0085}y", ['a' => "x\u{0085}y"]],
            'ls_is_not_a_break' => ["a: x\u{2028}y", ['a' => "x\u{2028}y"]],
            'ps_is_not_a_break' => ["a: x\u{2029}y", ['a' => "x\u{2029}y"]],
        ];
    }

    #[Test]
    #[DataProvider('escape_guards')]
    public function preserves_escaped_cr_and_binary(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function escape_guards(): array
    {
        return [
            'escaped_cr_survives' => ['a: "b\\rc"', ['a' => "b\rc"]],
            'binary_with_crlf' => ["!!binary aGVs\r\n bG8=", 'hello'],
        ];
    }

    #[Test]
    #[DataProvider('crlf_lf_equivalence')]
    public function crlf_input_parses_identically_to_lf(string $lfInput, string $crlfInput): void
    {
        self::assertSame(Yaml::parse($lfInput), Yaml::parse($crlfInput));
    }

    public static function crlf_lf_equivalence(): array
    {
        return [
            'nested_mapping_crlf' => ["a:\n  b: 1\n", str_replace("\n", "\r\n", "a:\n  b: 1\n")],
            'doc_start_crlf' => ["---\na: 1\n", str_replace("\n", "\r\n", "---\na: 1\n")],
            'flow_sequence_crlf' => ["a: [1,\n 2]", str_replace("\n", "\r\n", "a: [1,\n 2]")],
            'anchor_alias_crlf' => ["a: &x 1\nb: *x\n", str_replace("\n", "\r\n", "a: &x 1\nb: *x\n")],
            'literal_mixed_breaks' => ["a: |\n  x\n  y", str_replace("\n", "\r\n", "a: |\n  x\n  y")],
            'keep_chomp_double_break_crlf' => ["a: |+\n  x\n\n  y", str_replace("\n", "\r\n", "a: |+\n  x\n\n  y")],
        ];
    }

    #[Test]
    public function unterminated_flow_crlf(): void
    {
        $this->expectException(SyntaxException::class);

        try {
            Yaml::parse("a: [1,\r\n 2");
            self::fail(SyntaxException::class . ' expected');
        } catch (SyntaxException $exception) {
            self::assertSame('2:3: Unterminated flow collection', $exception->getMessage());
            self::assertSame(2, $exception->lineNumber);
            self::assertSame(3, $exception->column);

            throw $exception;
        }
    }

    #[Test]
    public function unknown_anchor_message_has_no_cr(): void
    {
        $this->expectException(AnchorNotFoundException::class);

        try {
            Yaml::parse("b: *miss\r\n");
            self::fail(AnchorNotFoundException::class . ' expected');
        } catch (AnchorNotFoundException $exception) {
            self::assertStringNotContainsString("\r", $exception->getMessage());
            self::assertSame(1, $exception->lineNumber);
            self::assertSame(4, $exception->column);

            throw $exception;
        }
    }

    #[Test]
    #[DataProvider('quoted_raw_cr')]
    public function quoted_raw_cr_throws_unsupported_feature(
        string $input,
        int $lineNumber,
        int $column,
        string $message,
    ): void {
        $this->expectException(UnsupportedFeatureException::class);

        try {
            Yaml::parse($input);
            self::fail(UnsupportedFeatureException::class . ' expected');
        } catch (UnsupportedFeatureException $exception) {
            self::assertSame($message, $exception->getMessage());
            self::assertSame($lineNumber, $exception->lineNumber);
            self::assertSame($column, $exception->column);

            throw $exception;
        }
    }

    public static function quoted_raw_cr(): array
    {
        return [
            'single_quoted_raw_cr_now_unsupported' => [
                "a: 'b\rc'",
                1,
                4,
                '1:4: Multi-line quoted scalars are not supported',
            ],
            'double_quoted_raw_cr_now_unsupported' => [
                "a: \"b\rc\"",
                1,
                4,
                '1:4: Multi-line quoted scalars are not supported',
            ],
        ];
    }

    #[Test]
    public function parses_multi_document_crlf_stream(): void
    {
        self::assertSame([['first' => 1], ['second' => 2]], Yaml::parseAll("--- first: 1\r\n---\r\nsecond: 2\r\n...\r\n"));
    }

    #[Test]
    public function parses_multi_document_crlf_file(): void
    {
        file_put_contents($this->path, "--- first: 1\r\n---\r\nsecond: 2\r\n...\r\n");

        self::assertSame([['first' => 1], ['second' => 2]], Yaml::parseAllFile($this->path));
    }
}
