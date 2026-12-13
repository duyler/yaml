<?php

declare(strict_types=1);

namespace Duyler\Yaml\Test\Functional;

use Duyler\Yaml\Contract\TagHandlerInterface;
use Duyler\Yaml\Exception\AliasCycleException;
use Duyler\Yaml\Exception\AliasLimitExceededException;
use Duyler\Yaml\Exception\DepthLimitExceededException;
use Duyler\Yaml\Exception\HandlerResultLimitExceededException;
use Duyler\Yaml\ParseConfig;
use Duyler\Yaml\TaggedValue;
use Duyler\Yaml\Yaml;
use PHPUnit\Framework\Attributes\Test;

use PHPUnit\Framework\TestCase;

use function array_fill;
use function implode;
use function microtime;

use function str_repeat;

class YamlLimitsTest extends TestCase
{
    #[Test]
    public function depth_above_default_limit_throws(): void
    {
        $input = str_repeat('[', 257) . str_repeat(']', 257);

        $this->expectException(DepthLimitExceededException::class);

        try {
            Yaml::parse($input);
            self::fail(DepthLimitExceededException::class . ' expected');
        } catch (DepthLimitExceededException $exception) {
            self::assertSame(1, $exception->lineNumber);

            throw $exception;
        }
    }

    #[Test]
    public function depth_at_custom_limit_throws(): void
    {
        $config = new ParseConfig(maxDepth: 2);

        $this->expectException(DepthLimitExceededException::class);

        Yaml::parse('[[[[1]]]]', $config);
    }

    #[Test]
    public function alias_513_throws_limit_exceeded(): void
    {
        $aliases = str_repeat('*x, ', 512) . '*x';
        $input = "a: &x 1\nb: [$aliases]";

        $this->expectException(AliasLimitExceededException::class);

        try {
            Yaml::parse($input);
            self::fail(AliasLimitExceededException::class . ' expected');
        } catch (AliasLimitExceededException $exception) {
            self::assertSame(2, $exception->lineNumber);

            throw $exception;
        }
    }

    #[Test]
    public function custom_max_aliases_threshold_is_enforced(): void
    {
        $config = new ParseConfig(maxAliases: 4);
        $input = "a: &x 1\nb: [*x, *x, *x, *x, *x]";

        $this->expectException(AliasLimitExceededException::class);

        try {
            Yaml::parse($input, $config);
            self::fail(AliasLimitExceededException::class . ' expected');
        } catch (AliasLimitExceededException $exception) {
            self::assertSame(2, $exception->lineNumber);

            throw $exception;
        }
    }

    #[Test]
    public function billion_laughs_fixture_parses_compactly_without_amplification(): void
    {
        $input = "a: &a [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]\n"
            . 'b: &b [' . str_repeat('*a, ', 9) . '*a]'
            . "\nc: &c [" . str_repeat('*b, ', 9) . '*b]'
            . "\nd: &d [" . str_repeat('*c, ', 9) . '*c]'
            . "\ne: [" . str_repeat('*d, ', 9) . '*d]';

        $result = Yaml::parse($input);

        self::assertCount(10, $result['a']);
        self::assertCount(10, $result['b']);
        self::assertCount(10, $result['e']);
        self::assertSame($result['a'], $result['b'][0]);
        self::assertSame($result['d'], $result['e'][0]);
        self::assertSame(0, $result['e'][0][0][0][0][0]);
    }

    #[Test]
    public function cyclic_alias_throws_cycle_exception(): void
    {
        $this->expectException(AliasCycleException::class);

        try {
            Yaml::parse('a: &x [*x]');
            self::fail(AliasCycleException::class . ' expected');
        } catch (AliasCycleException $exception) {
            self::assertSame('1:8: Alias cycle detected on anchor "x"', $exception->getMessage());

            throw $exception;
        }
    }

    #[Test]
    public function block_nesting_depth_above_limit_throws(): void
    {
        $lines = [];
        for ($i = 0; $i < 257; $i++) {
            $lines[] = str_repeat(' ', $i) . 'k' . $i . ':';
        }
        $input = implode("\n", $lines);

        $this->expectException(DepthLimitExceededException::class);

        try {
            Yaml::parse($input);
            self::fail(DepthLimitExceededException::class . ' expected');
        } catch (DepthLimitExceededException $exception) {
            self::assertSame(257, $exception->lineNumber);

            throw $exception;
        }
    }

    #[Test]
    public function composer_depth_counter_stops_alias_unfolding_beyond_limit(): void
    {
        $lines = ['n1: &n1', '  child: 0'];
        for ($i = 2; $i <= 20; $i++) {
            $lines[] = "n$i: &n$i";
            $lines[] = '  child: *n' . ($i - 1);
        }
        $lines[] = 'end: *n20';
        $config = new ParseConfig(maxDepth: 10);

        $this->expectException(DepthLimitExceededException::class);

        try {
            Yaml::parse(implode("\n", $lines), $config);
            self::fail(DepthLimitExceededException::class . ' expected');
        } catch (DepthLimitExceededException $exception) {
            self::assertLessThan(40, $exception->lineNumber);

            throw $exception;
        }
    }

    #[Test]
    public function merge_unfolding_is_limited_by_composer_depth(): void
    {
        $lines = ['m1: &m1 {k: 0}'];
        for ($i = 2; $i <= 12; $i++) {
            $lines[] = "m$i: &m$i {<<: *m" . ($i - 1) . '}';
        }
        $lines[] = 'end: {<<: *m12}';
        $config = new ParseConfig(maxDepth: 10);

        $this->expectException(DepthLimitExceededException::class);

        try {
            Yaml::parse(implode("\n", $lines), $config);
            self::fail(DepthLimitExceededException::class . ' expected');
        } catch (DepthLimitExceededException $exception) {
            self::assertStringEndsWith('Maximum merge unfolding depth exceeded', $exception->getMessage());

            throw $exception;
        }
    }

    #[Test]
    public function depth_inside_limit_parses(): void
    {
        $input = str_repeat('[', 256) . str_repeat(']', 256);

        self::assertIsArray(Yaml::parse($input));
    }

    #[Test]
    public function merge_chain_at_exact_unfold_limit_parses(): void
    {
        $lines = ['m1: &m1 {k: 0}'];
        for ($i = 2; $i <= 10; $i++) {
            $lines[] = "m$i: &m$i {<<: *m" . ($i - 1) . '}';
        }
        $lines[] = 'end: {<<: *m10}';
        $config = new ParseConfig(maxDepth: 10);

        $result = Yaml::parse(implode("\n", $lines), $config);

        self::assertIsArray($result);
        self::assertSame(['k' => 0], $result['end']);
    }

    #[Test]
    public function merge_cache_hit_height_guard_bounds_are_exact(): void
    {
        $atLimit = "a: &a {v1: {v2: 0}}\ndeep: {mid: {leaf: {<<: [*a, *a]}}}";
        $overLimit = "a: &a {v1: {v2: {v3: 0}}}\nshallow: {<<: *a}\ndeep: {mid: {leaf: {<<: *a}}}";
        $config = new ParseConfig(maxDepth: 6);

        $result = Yaml::parse($atLimit, $config);

        self::assertSame(['v1' => ['v2' => 0]], $result['deep']['mid']['leaf']);

        $this->expectException(DepthLimitExceededException::class);

        Yaml::parse($overLimit, $config);
    }

    #[Test]
    public function merge_input_over_both_depth_limits_throws_depth_exception(): void
    {
        $lines = [
            'm1: &m1 {k: 0}',
            'm2: &m2 {pad: {p1: {p2: 0}}, <<: *m1}',
        ];
        for ($i = 3; $i <= 7; $i++) {
            $lines[] = "m$i: &m$i {<<: *m" . ($i - 1) . '}';
        }
        $lines[] = 'end: {deep: {seat: {<<: *m7}}}';
        $config = new ParseConfig(maxDepth: 6);

        $this->expectException(DepthLimitExceededException::class);

        Yaml::parse(implode("\n", $lines), $config);
    }

    #[Test]
    public function block_sequence_nesting_depth_above_limit_throws(): void
    {
        $lines = [];
        for ($i = 0; $i < 257; $i++) {
            $lines[] = str_repeat(' ', $i) . '-';
        }
        $input = implode("\n", $lines);

        $this->expectException(DepthLimitExceededException::class);

        try {
            Yaml::parse($input);
            self::fail(DepthLimitExceededException::class . ' expected');
        } catch (DepthLimitExceededException $exception) {
            self::assertSame(257, $exception->lineNumber);

            throw $exception;
        }
    }

    #[Test]
    public function compact_sequence_nesting_depth_above_limit_throws(): void
    {
        $input = str_repeat('- ', 300) . 'a';

        $this->expectException(DepthLimitExceededException::class);

        try {
            Yaml::parse($input);
            self::fail(DepthLimitExceededException::class . ' expected');
        } catch (DepthLimitExceededException $exception) {
            self::assertSame(1, $exception->lineNumber);

            throw $exception;
        }
    }

    #[Test]
    public function alias_chain_b2_l32_parses_within_budget(): void
    {
        $lines = ['n1: &n1 [x]'];
        for ($i = 2; $i <= 32; $i++) {
            $lines[] = 'n' . $i . ': &n' . $i . ' [*n' . ($i - 1) . ', *n' . ($i - 1) . ']';
        }
        $lines[] = 'end: *n32';
        $input = implode("\n", $lines);

        $start = microtime(true);
        $result = Yaml::parse($input);
        $elapsed = microtime(true) - $start;

        $leaf = $result['end'];
        for ($i = 0; $i < 31; $i++) {
            $leaf = $leaf[1];
        }
        self::assertSame(['x'], $leaf);
        self::assertLessThan(1.0, $elapsed);
    }

    #[Test]
    public function billion_laughs_9x9_parses_within_budget(): void
    {
        $lines = ['a1: &a1 [' . str_repeat('0, ', 8) . '0]'];
        for ($i = 2; $i <= 9; $i++) {
            $lines[] = 'a' . $i . ': &a' . $i . ' [' . str_repeat('*a' . ($i - 1) . ', ', 8) . '*a' . ($i - 1) . ']';
        }
        $lines[] = 'end: *a9';
        $input = implode("\n", $lines);

        $start = microtime(true);
        $result = Yaml::parse($input);
        $elapsed = microtime(true) - $start;

        self::assertCount(9, $result['a9']);
        self::assertSame($result['a8'], $result['a9'][0]);
        self::assertSame(0, $result['end'][0][0][0][0][0][0][0][0][0]);
        self::assertLessThan(1.0, $elapsed);
    }

    #[Test]
    public function alternating_merge_chain_parses_within_budget(): void
    {
        $pairs = 24;
        $lines = ['m1: &m1 {k: 0}'];
        $previous = 'm1';
        for ($i = 1; $i <= $pairs; $i++) {
            $lines[] = 'v' . $i . ': &v' . $i . ' {a: *' . $previous . ', b: *' . $previous . '}';
            $previous = 'm' . ($i + 1);
            $lines[] = $previous . ': &' . $previous . ' {<<: *v' . $i . '}';
        }
        $lines[] = 'end: *' . $previous;
        $input = implode("\n", $lines);

        $start = microtime(true);
        $result = Yaml::parse($input);
        $elapsed = microtime(true) - $start;

        $leaf = $result['end'];
        for ($i = 0; $i < $pairs; $i++) {
            $leaf = $leaf['a'];
        }
        self::assertSame(0, $leaf['k']);
        self::assertLessThan(2.0, $elapsed);
    }

    #[Test]
    public function identity_handler_chain_throws_traversal_limit_within_budget(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return $value->value;
            }
        };
        $config = new ParseConfig(tagHandlers: ['!id' => $handler]);
        $lines = ['n1: &n1 !id [x]'];
        for ($i = 2; $i <= 64; $i++) {
            $lines[] = 'n' . $i . ': &n' . $i . ' !id [*n' . ($i - 1) . ', *n' . ($i - 1) . ']';
        }
        $lines[] = 'end: *n64';
        $input = implode("\n", $lines);

        $start = microtime(true);
        $this->expectException(HandlerResultLimitExceededException::class);

        try {
            Yaml::parse($input, $config);
            self::fail(HandlerResultLimitExceededException::class . ' expected');
        } catch (HandlerResultLimitExceededException $exception) {
            $elapsed = microtime(true) - $start;
            self::assertStringContainsString('!id', $exception->getMessage());
            self::assertLessThan(5.0, $elapsed);

            throw $exception;
        }
    }

    #[Test]
    public function pass_through_handler_chain_throws_traversal_limit_within_budget(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return $value;
            }
        };
        $config = new ParseConfig(tagHandlers: ['!keep' => $handler]);
        $lines = ['n1: &n1 !keep [x]'];
        for ($i = 2; $i <= 64; $i++) {
            $lines[] = 'n' . $i . ': &n' . $i . ' !keep [*n' . ($i - 1) . ', *n' . ($i - 1) . ']';
        }
        $lines[] = 'end: *n64';
        $input = implode("\n", $lines);

        $start = microtime(true);
        $this->expectException(HandlerResultLimitExceededException::class);

        try {
            Yaml::parse($input, $config);
            self::fail(HandlerResultLimitExceededException::class . ' expected');
        } catch (HandlerResultLimitExceededException $exception) {
            $elapsed = microtime(true) - $start;
            self::assertStringContainsString('!keep', $exception->getMessage());
            self::assertLessThan(5.0, $elapsed);

            throw $exception;
        }
    }

    #[Test]
    public function handler_result_at_exact_visit_limit_parses_within_budget(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return array_fill(0, 1_048_575, 0);
            }
        };
        $config = new ParseConfig(tagHandlers: ['!fill' => $handler]);

        $start = microtime(true);
        $result = Yaml::parse('a: !fill 0', $config);
        $elapsed = microtime(true) - $start;

        self::assertCount(1_048_575, $result['a']);
        self::assertLessThan(1.0, $elapsed);
    }

    #[Test]
    public function handler_result_over_visit_limit_throws_within_budget(): void
    {
        $handler = new class implements TagHandlerInterface {
            public function resolve(TaggedValue $value): mixed
            {
                return array_fill(0, 1_048_576, 0);
            }
        };
        $config = new ParseConfig(tagHandlers: ['!fill' => $handler]);

        $start = microtime(true);
        $this->expectException(HandlerResultLimitExceededException::class);

        try {
            Yaml::parse('a: !fill 0', $config);
            self::fail(HandlerResultLimitExceededException::class . ' expected');
        } catch (HandlerResultLimitExceededException $exception) {
            $elapsed = microtime(true) - $start;
            self::assertStringContainsString('!fill', $exception->getMessage());
            self::assertLessThan(1.0, $elapsed);

            throw $exception;
        }
    }
}
