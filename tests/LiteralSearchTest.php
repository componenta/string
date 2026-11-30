<?php

declare(strict_types=1);

use Componenta\String\Internal\LiteralSearch;

it('handles both short and long anchors and preserves first and last overlaps', function (): void {
    foreach ([1, 2, 63, 64, 65, 66, 129] as $length) {
        $needle = str_repeat('a', $length);
        $value = str_repeat('a', $length + 4);
        expect(LiteralSearch::first($value, $needle))->toBe(0)
            ->and(LiteralSearch::last($value, $needle))->toBe(4)
            ->and(LiteralSearch::first($value, $needle, 4))->toBe(4)
            ->and(LiteralSearch::first($value, $needle, 5))->toBeFalse()
            ->and(LiteralSearch::first(substr($value, 0, $length - 1), $needle))->toBeFalse()
            ->and(LiteralSearch::last(substr($value, 0, $length - 1), $needle))->toBeFalse();
    }
});

it('rejects false prefix and suffix anchors without missing a later or earlier full match', function (): void {
    $needle = str_repeat('a', 64) . 'b' . str_repeat('a', 64);
    $falseAnchor = str_repeat('a', 160);
    $value = $falseAnchor . 'x' . $needle . 'y' . $needle . 'z' . $falseAnchor;
    $first = strlen($falseAnchor) + 1;
    $last = $first + strlen($needle) + 1;

    expect(LiteralSearch::first($value, $needle))->toBe($first)
        ->and(LiteralSearch::first($value, $needle, $first + 1))->toBe($last)
        ->and(LiteralSearch::last($value, $needle))->toBe($last)
        ->and(LiteralSearch::first($falseAnchor, $needle))->toBeFalse()
        ->and(LiteralSearch::last($falseAnchor, $needle))->toBeFalse()
        ->and(LiteralSearch::first(str_repeat('b', 500) . str_repeat('a', 64), $needle))->toBeFalse()
        ->and(LiteralSearch::last(str_repeat('a', 64) . str_repeat('b', 500), $needle))->toBeFalse()
        ->and(LiteralSearch::first(str_repeat('b', 500), $needle))->toBeFalse()
        ->and(LiteralSearch::last(str_repeat('b', 500), $needle))->toBeFalse();
});

it('agrees with native search for deterministic binary patterns and all valid offsets', function (): void {
    $checks = 0;
    foreach (["a", "ab", "a\0", "\xFF\0\x80", 'abcab'] as $period) {
        foreach ([63, 64, 65, 96, 129] as $length) {
            $needle = substr(str_repeat($period, 140), 0, $length);
            $broken = substr_replace($needle, '!', intdiv($length, 2), 1);
            foreach ([$needle . $broken . $needle, $broken . $needle . $broken, $broken . $broken, str_repeat($period, 90)] as $value) {
                expect(LiteralSearch::last($value, $needle))->toBe(strrpos($value, $needle));
                for ($offset = 0; $offset <= strlen($value); ++$offset) {
                    $actual = LiteralSearch::first($value, $needle, $offset);
                    $expected = strpos($value, $needle, $offset);
                    if ($actual !== $expected) {
                        throw new RuntimeException(sprintf('Literal mismatch: length %d, offset %d.', $length, $offset));
                    }
                    ++$checks;
                }
            }
        }
    }

    expect($checks)->toBeGreaterThan(10000);
});

it('does not skip a complete match immediately after a rejected anchor', function (): void {
    $needle = str_repeat('a', 64) . 'b';
    $value = 'a' . $needle;
    expect(LiteralSearch::first($value, $needle))->toBe(1)
        ->and(LiteralSearch::first($value, $needle, 1))->toBe(1)
        ->and(LiteralSearch::last($needle, $needle))->toBe(0);
});

it('keeps the correct last occurrence at zero or one after rejecting a later suffix', function (): void {
    $needle = str_repeat('a', 65);
    $tail = 'b' . str_repeat('a', 64);

    expect(LiteralSearch::last($needle . $tail, $needle))->toBe(0)
        ->and(LiteralSearch::last('a' . $needle . $tail, $needle))->toBe(1)
        ->and(LiteralSearch::last($tail, $needle))->toBeFalse()
        ->and(LiteralSearch::last($needle, $needle))->toBe(0)
        ->and(LiteralSearch::first($needle, $needle))->toBe(0);
});

it('uses complementary anchors only within eligible matching ranges', function (): void {
    $left = str_repeat('a', 64);
    $right = str_repeat('b', 64);
    $needle = $left . 'X' . $right;
    $falsePrefix = $left . 'Y' . $right;
    $falseSuffix = $left . 'Z' . $right;

    // A suffix strictly before the first possible full candidate is not
    // sufficient, and a prefix at the rejected last candidate is not a match.
    expect(LiteralSearch::first($right . $left . str_repeat('z', 80), $needle))->toBeFalse()
        ->and(LiteralSearch::last(str_repeat('z', 80) . $right . $left, $needle))->toBeFalse()
        ->and(LiteralSearch::last($falseSuffix, $needle))->toBeFalse()
        ->and(LiteralSearch::first($falsePrefix, $needle))->toBeFalse();

    $value = $right . $falsePrefix . '!' . $needle . '!' . $falseSuffix . $left;
    $position = strlen($right . $falsePrefix . '!');
    expect(LiteralSearch::first($value, $needle))->toBe($position)
        ->and(LiteralSearch::last($value, $needle))->toBe($position)
        ->and(LiteralSearch::first($value, $needle, $position))->toBe($position)
        ->and(LiteralSearch::first($value, $needle, $position + 1))->toBeFalse();

    // The full match starts exactly one byte after the rejected prefix,
    // or exactly one byte before the rejected suffix.
    expect(LiteralSearch::first('a' . $left . 'b', $left . 'b'))->toBe(1)
        ->and(LiteralSearch::last('a' . $right . 'b', 'a' . $right))->toBe(0);
});

it('avoids building a long prefix table when an eligible complementary anchor is absent', function (): void {
    $value = str_repeat('a', 256_000);
    $first = str_repeat('a', 128_000) . 'b';
    $last = 'b' . str_repeat('a', 128_000);
    // Warm up the class and measuring functions before resetting the peak.
    expect(LiteralSearch::first('a', 'a'))->toBe(0)
        ->and(LiteralSearch::last('a', 'a'))->toBe(0);

    foreach ([
        static fn(): int|false => LiteralSearch::first($value, $first),
        static fn(): int|false => LiteralSearch::last($value, $last),
    ] as $search) {
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $result = $search();
        $allocated = memory_get_peak_usage() - $before;
        expect($result)->toBeFalse()
            // Generous allowance for VM/coverage bookkeeping, but far
            // below the 512,004-byte KMP table for this needle.
            ->and($allocated)->toBeLessThan(256_000);
    }
});

it('does not rescan or allocate a prefix table for an already rejected sole anchor pair', function (): void {
    $left = str_repeat('a', 128_000);
    $right = str_repeat('b', 128_000);
    $needle = $left . 'X' . $right;
    $value = $left . 'Y' . $right . 'z';

    // Both anchors exist, but only at the already rejected candidate.
    // Including that candidate again would allocate a 1 MB KMP table.
    expect(LiteralSearch::first('a', 'a'))->toBe(0)
        ->and(LiteralSearch::last('a', 'a'))->toBe(0);

    foreach ([
        static fn(): int|false => LiteralSearch::first($value, $needle),
        static fn(): int|false => LiteralSearch::last($value, $needle),
    ] as $search) {
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $result = $search();
        $allocated = memory_get_peak_usage() - $before;

        expect($result)->toBeFalse()
            ->and($allocated)->toBeLessThan(256_000);
    }
});
