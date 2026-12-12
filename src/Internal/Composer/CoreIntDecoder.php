<?php

declare(strict_types=1);

namespace Duyler\Yaml\Internal\Composer;

use function preg_match;
use function substr;
use function octdec;
use function hexdec;
use function is_float;
use function filter_var;

use const FILTER_VALIDATE_INT;

final class CoreIntDecoder
{
    private const string INT_DECIMAL_PATTERN = CoreSchemaPatterns::INT_DECIMAL_PATTERN;
    private const string INT_OCTAL_PATTERN = CoreSchemaPatterns::INT_OCTAL_PATTERN;
    private const string INT_HEX_PATTERN = CoreSchemaPatterns::INT_HEX_PATTERN;

    public static function decode(string $raw): int|string|null
    {
        if (preg_match(self::INT_OCTAL_PATTERN, $raw) === 1) {
            $n = octdec(substr($raw, 2));

            return is_float($n) ? $raw : $n;
        }
        if (preg_match(self::INT_HEX_PATTERN, $raw) === 1) {
            $n = self::hexToNumber(substr($raw, 2));

            return is_float($n) ? $raw : $n;
        }
        if (preg_match(self::INT_DECIMAL_PATTERN, $raw) === 1) {
            $validated = filter_var($raw, FILTER_VALIDATE_INT);

            return false === $validated ? $raw : $validated;
        }

        return null;
    }

    private static function hexToNumber(string $hexDigits): int|float
    {
        return hexdec($hexDigits);
    }
}
