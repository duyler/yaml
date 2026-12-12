<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Qa;

use Duyler\Yaml\Exception\InvalidEncodingException;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QaReadmeLimitationsEdgeCasesTest extends TestCase
{
    #[Test]
    public function binary_tag_returns_raw_invalid_utf8_byte(): void
    {
        self::assertSame("\x80", Yaml::parse('!!binary gA=='));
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
