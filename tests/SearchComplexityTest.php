<?php

declare(strict_types=1);

use Componenta\String\LengthUnit;
use function Componenta\String\str_before;
use function Componenta\String\str_position;

// These are resource-regression tests, not microbenchmarks. Use process CPU
// time on Linux so a slow or contended CI runner does not cause a false alarm.
// The absolute floor avoids judging ratios of very short measurements.
it('keeps adversarial literal search growth below quadratic', function (string $scenario): void {
    $cpuTime = static function (): float {
        $usage = getrusage();

        return ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'])
            + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1_000_000;
    };

    $measure = static function (int $size) use ($scenario, $cpuTime): float {
        $value = str_repeat('a', $size);
        $needle = str_repeat('a', intdiv($size, 2)) . 'b';

        if ($scenario === 'last with absent prefix anchor') {
            $needle = 'b' . str_repeat('a', intdiv($size, 2));
        } elseif ($scenario === 'first with false complementary anchors' || $scenario === 'last with false suffix anchor') {
            $needle = str_repeat('a', intdiv($size, 4)) . 'b' . str_repeat('a', intdiv($size, 4));
        } elseif ($scenario === 'grapheme partial matches') {
            $cluster = "a\u{0301}";
            $value = str_repeat($cluster, intdiv($size, 3));
            $needle = str_repeat($cluster, intdiv($size, 6)) . 'a';
        }

        $start = PHP_OS_FAMILY === 'Linux' ? $cpuTime() : 0.0;
        $actual = match ($scenario) {
            'first byte match', 'first with false complementary anchors' => str_position($value, $needle, unit: LengthUnit::Byte),
            'first code-point match' => str_position($value, $needle, unit: LengthUnit::CodePoint),
            'last with absent suffix anchor', 'last with absent prefix anchor', 'last with false suffix anchor' => str_before($value, $needle, last: true),
            'grapheme partial matches' => str_position($value, $needle),
            default => throw new LogicException('Unknown complexity scenario.'),
        };
        $elapsed = PHP_OS_FAMILY === 'Linux' ? $cpuTime() - $start : 0.0;
        expect($actual)->toBeNull();

        return $elapsed;
    };

    $small = $measure(120_000);
    $large = $measure(240_000);

    if (PHP_OS_FAMILY === 'Linux') {
        // Doubling a linear input should not quadruple CPU time. Allow a
        // generous margin and do not constrain small, noisy measurements.
        // On other platforms the same inputs still check exact results.
        expect($large)->toBeLessThanOrEqual(max(0.35, 3.4 * $small));
    }
})->with([
    'first byte match',
    'first with false complementary anchors',
    'first code-point match',
    'last with absent suffix anchor',
    'last with absent prefix anchor',
    'last with false suffix anchor',
    'grapheme partial matches',
]);
