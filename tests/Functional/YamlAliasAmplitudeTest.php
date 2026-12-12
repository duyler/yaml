<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Functional;

use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function implode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function range;

class YamlAliasAmplitudeTest extends TestCase
{
    private const int PEAK_DELTA_LIMIT = 64 * 1024 * 1024;

    #[Test]
    public function repeated_alias_deployments_do_not_amplify_peak_memory(): void
    {
        $items = implode(', ', range(1, 50000));
        $aliases = implode(', ', array_fill(0, 100, '*x'));
        $input = "a: &x [$items]\nb: [$aliases]";

        $usageBefore = memory_get_usage(true);
        $result = Yaml::parse($input);
        $peakDelta = memory_get_peak_usage(true) - $usageBefore;

        self::assertCount(100, $result['b']);
        self::assertSame($result['a'], $result['b'][0]);
        self::assertSame($result['a'], $result['b'][99]);
        self::assertLessThan(self::PEAK_DELTA_LIMIT, $peakDelta);
    }
}
