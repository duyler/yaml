<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Qa;

use Duyler\Yaml\Exception\DuplicateKeyException;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use const INF;
use const PHP_INT_MAX;
use const PHP_INT_MIN;

final class QaScalarEscapeIntFallbackEdgeCasesTest extends TestCase
{
    #[Test]
    #[DataProvider('decimal_boundary_inputs')]
    public function int_decimal_boundaries_are_exact(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function decimal_boundary_inputs(): array
    {
        return [
            'int_max_stays_int' => ['n: 9223372036854775807', ['n' => PHP_INT_MAX]],
            'first_above_int_max_is_string' => ['n: 9223372036854775808', ['n' => '9223372036854775808']],
            'int_min_stays_int' => ['n: -9223372036854775808', ['n' => PHP_INT_MIN]],
            'first_below_int_min_is_string' => ['n: -9223372036854775809', ['n' => '-9223372036854775809']],
            'signed_int_max_stays_int' => ['n: +9223372036854775807', ['n' => PHP_INT_MAX]],
        ];
    }

    #[Test]
    #[DataProvider('radix_boundary_inputs')]
    public function int_octal_and_hex_boundaries_are_symmetric(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function radix_boundary_inputs(): array
    {
        return [
            'octal_int_max_stays_int' => ['n: 0o777777777777777777777', ['n' => PHP_INT_MAX]],
            'first_octal_above_int_max_is_string' => ['n: 0o1000000000000000000000', ['n' => '0o1000000000000000000000']],
            'first_hex_above_int_max_is_string' => ['n: 0x8000000000000000', ['n' => '0x8000000000000000']],
            'hex_two_pow64_minus_one_is_string' => ['n: 0xFFFFFFFFFFFFFFFF', ['n' => '0xFFFFFFFFFFFFFFFF']],
        ];
    }

    #[Test]
    #[DataProvider('tagged_boundary_inputs')]
    public function tagged_int_boundaries_match_plain_path(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function tagged_boundary_inputs(): array
    {
        return [
            'tagged_int_max_passes_through' => ['t: !!int 9223372036854775807', ['t' => PHP_INT_MAX]],
            'tagged_first_above_int_max_is_string' => ['t: !!int 9223372036854775808', ['t' => '9223372036854775808']],
            'tagged_octal_int_max_stays_int' => ['t: !!int 0o777777777777777777777', ['t' => PHP_INT_MAX]],
            'tagged_quoted_hex_overflow_is_string' => ["t: !!int '0xFFFFFFFFFFFFFFFFFFFF'", ['t' => '0xFFFFFFFFFFFFFFFFFFFF']],
        ];
    }

    #[Test]
    public function out_of_range_int_key_coexists_with_int_key(): void
    {
        $result = Yaml::parse("99999999999999999999: a\n9223372036854775807: b");

        self::assertSame(['99999999999999999999' => 'a', 9223372036854775807 => 'b'], $result);
    }

    #[Test]
    public function duplicate_out_of_range_int_key_still_throws(): void
    {
        $this->expectException(DuplicateKeyException::class);

        Yaml::parse("99999999999999999999: a\n99999999999999999999: b");
    }

    #[Test]
    #[DataProvider('escaped_slash_edge_inputs')]
    public function escaped_slash_edges(string $input, mixed $expected): void
    {
        self::assertSame($expected, Yaml::parse($input));
    }

    public static function escaped_slash_edge_inputs(): array
    {
        return [
            'single_quoted_keeps_backslash_slash_literal' => ['a: \'x\/y\'', ['a' => 'x\\/y']],
            'value_start_decodes_to_slash' => ['a: "\/path"', ['a' => '/path']],
            'double_quoted_key_decodes_to_slash' => ['"a\/b": 1', ['a/b' => 1]],
            'composite_with_hex_escape' => ['a: "\\/\\x41"', ['a' => '/A']],
            'plain_slash_untouched' => ['a: x/y', ['a' => 'x/y']],
        ];
    }

    #[Test]
    public function float_literal_overflow_stays_inf(): void
    {
        self::assertSame(['n' => INF, 'm' => -INF], Yaml::parse("n: 1e999\nm: -1e999"));
    }

    #[Test]
    public function crlf_input_with_escape_and_int_fallback_combined(): void
    {
        $input = "a: \"\\/\"\r\nn: 99999999999999999999\r\nm: !!int '0xFFFFFFFFFFFFFFFFFFFF'\r\n";

        self::assertSame(
            ['a' => '/', 'n' => '99999999999999999999', 'm' => '0xFFFFFFFFFFFFFFFFFFFF'],
            Yaml::parse($input),
        );
    }
}
