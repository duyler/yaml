<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Qa;

use Duyler\Yaml\Exception\SyntaxException;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QaCrlfEdgeCasesTest extends TestCase
{
    #[Test]
    #[DataProvider('crlf_edge_inputs')]
    public function parses_crlf_edge_input(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function crlf_edge_inputs(): array
    {
        return [
            'tag_directive_crlf_expands_builtin_shorthand' => [
                "%TAG !! tag:yaml.org,2002:\r\n---\r\nroot: !!str 12",
                ['root' => '12'],
            ],
            'comment_line_crlf' => ["# comment\r\na: 1\r\n", ['a' => 1]],
            'bom_with_crlf' => ["\u{FEFF}a: 1\r\n", ['a' => 1]],
            'shorthand_tag_tail_crlf' => ["a: !!str 1\r\n", ['a' => '1']],
            'anchor_with_tag_on_crlf' => ["a: &x !!str 1\r\nb: *x\r\n", ['a' => '1', 'b' => '1']],
            'literal_strip_chomping_crlf' => ["a: |-\r\n  x\r\n  y\r\n", ['a' => "x\ny"]],
            'cr_only_document_is_null' => ["\r", null],
            'crlf_only_document_is_null' => ["\r\n", null],
        ];
    }

    #[Test]
    public function c0_gate_fires_after_crlf_with_physical_coordinates(): void
    {
        $this->expectException(SyntaxException::class);

        try {
            Yaml::parse("a: 1\r\nb: \x01");
            self::fail(SyntaxException::class . ' expected');
        } catch (SyntaxException $exception) {
            self::assertSame('2:4: Raw control character is not allowed', $exception->getMessage());
            self::assertSame(2, $exception->lineNumber);
            self::assertSame(4, $exception->column);

            throw $exception;
        }
    }

    #[Test]
    public function tab_in_indentation_after_crlf_throws(): void
    {
        $this->expectException(SyntaxException::class);

        try {
            Yaml::parse("a: |\r\n\tx");
            self::fail(SyntaxException::class . ' expected');
        } catch (SyntaxException $exception) {
            self::assertSame('2:1: Tab in indentation', $exception->getMessage());
            self::assertSame(2, $exception->lineNumber);
            self::assertSame(1, $exception->column);

            throw $exception;
        }
    }
}
