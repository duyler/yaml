<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Qa;

use Duyler\Yaml\Exception\FileNotFoundException;
use Duyler\Yaml\Exception\FileNotReadableException;
use Duyler\Yaml\Exception\ParseException;
use Duyler\Yaml\Exception\YamlException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function is_a;

final class QaReadmeFileExceptionHierarchyTest extends TestCase
{
    #[Test]
    #[DataProvider('file_level_exception_classes')]
    public function file_level_errors_are_yaml_exceptions_but_not_parse_exceptions(string $exceptionClass): void
    {
        self::assertTrue(is_a($exceptionClass, YamlException::class, true));
        self::assertFalse(is_a($exceptionClass, ParseException::class, true));
    }

    public static function file_level_exception_classes(): array
    {
        return [
            [FileNotFoundException::class],
            [FileNotReadableException::class],
        ];
    }
}
