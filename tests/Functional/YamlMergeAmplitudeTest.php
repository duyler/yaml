<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Functional;

use Duyler\Yaml\TaggedValue;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function array_map;
use function implode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function microtime;
use function range;

class YamlMergeAmplitudeTest extends TestCase
{
    private const int PEAK_DELTA_LIMIT = 96 * 1024 * 1024;
    private const float ELAPSED_LIMIT = 15.0;

    #[Test]
    public function repeated_merge_sources_do_not_amplify(): void
    {
        $entries = implode(', ', array_map(
            static fn(int $i): string => 'k' . $i . ': ' . $i,
            range(1, 50000),
        ));
        $aliases = implode(', ', array_fill(0, 400, '*a'));
        $input = "a: &a {{$entries}}\nb: {<<: [{$aliases}]}";

        $usageBefore = memory_get_usage(true);
        $start = microtime(true);
        $result = Yaml::parse($input);
        $elapsed = microtime(true) - $start;
        $peakDelta = memory_get_peak_usage(true) - $usageBefore;

        self::assertCount(50000, $result['b']);
        self::assertSame($result['a'], $result['b']);
        self::assertSame(1, $result['b']['k1']);
        self::assertSame(50000, $result['b']['k50000']);
        self::assertLessThan(self::ELAPSED_LIMIT, $elapsed);
        self::assertLessThan(self::PEAK_DELTA_LIMIT, $peakDelta);
    }

    #[Test]
    public function repeated_merge_sources_keep_first_wins_order(): void
    {
        $input = "x: &x {k: from_x, only_x: 1}\ny: &y {k: from_y, only_y: 2}\nm: {<<: [*x, *y, *x, *y]}";

        $result = Yaml::parse($input);

        self::assertSame(['k' => 'from_x', 'only_x' => 1, 'only_y' => 2], $result['m']);
    }

    #[Test]
    public function tagged_merge_source_composes_pre_tag_mapping(): void
    {
        $input = "a: &a !custom {k: v}\nb: {<<: [*a, *a]}";

        $result = Yaml::parse($input);

        self::assertInstanceOf(TaggedValue::class, $result['a']);
        self::assertSame('!custom', $result['a']->tag);
        self::assertSame(['k' => 'v'], $result['a']->value);
        self::assertSame(['k' => 'v'], $result['b']);
    }
}
