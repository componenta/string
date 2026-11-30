<?php

declare(strict_types=1);

use Componenta\String\Internal\LiteralMatchCursor;

it('returns exactly the native literal match for nondecreasing byte offsets', function (): void {
    $cases = [
        ['ababa', 'aba', [0, 0, 1, 2, 3, 5]],
        [str_repeat('ab', 120) . 'ac' . str_repeat('ab', 120), str_repeat('ab', 40), [0, 1, 2, 30, 42, 159, 160, 161, 200, 320, 400, 482]],
        [str_repeat("\0\xFFa", 160) . "\xFF", str_repeat("\0\xFFa", 40), [0, 1, 3, 4, 97, 200, 360, 361, 480, 481]],
        [str_repeat('ab', 64) . 'ac' . str_repeat('ab', 200) . 'ac', str_repeat('ab', 64) . 'ac', [0, 1, 2, 130, 131, 402, 403, 404, 532]],
    ];

    foreach ($cases as [$value, $needle, $offsets]) {
        $cursor = new LiteralMatchCursor($value, $needle, 0);
        foreach ($offsets as $offset) {
            expect($cursor->findAtOrAfter($offset))->toBe(strpos($value, $needle, $offset));
        }
    }
});

it('matches a deterministic corpus of overlapping binary patterns against native search', function (): void {
    $alphabet = ["a", "b", "\0", "\xFF"];
    $checks = 0;

    // Deterministic patterns with varying periods, including bytes that have
    // no Unicode meaning. No global random generator state is changed.
    for ($seed = 0; $seed < 40; ++$seed) {
        $period = '';
        for ($index = 0; $index < 3 + $seed % 11; ++$index) {
            $period .= $alphabet[($seed * 7 + $index * $index + $index * ($seed % 3)) % 4];
        }

        $value = str_repeat($period, 30) . "\xFE" . str_repeat($period, 40);
        $needle = substr(str_repeat($period, 32), $seed % strlen($period), 64 + $seed);
        $cursor = new LiteralMatchCursor($value, $needle, 0);

        for ($offset = 0; $offset <= strlen($value);) {
            $expected = strpos($value, $needle, $offset);
            $actual = $cursor->findAtOrAfter($offset);
            if ($actual !== $expected) {
                throw new RuntimeException(sprintf('Byte match mismatch for seed %d, offset %d.', $seed, $offset));
            }

            ++$checks;
            if ($actual === false) {
                break;
            }

            $offset = $actual + 1 + $seed % 7;
        }
    }

    expect($checks)->toBeGreaterThan(500);
});

it('preserves long failure links beyond 16-bit offsets', function (): void {
    $needle = str_repeat('ab', 40000) . 'a';
    $value = str_repeat('ab', 40004) . 'x' . str_repeat('ab', 40003) . 'a';
    $cursor = new LiteralMatchCursor($value, $needle, 0);

    foreach ([0, 1, 3, 7, 9, 80011, 80012, strlen($value)] as $offset) {
        expect($cursor->findAtOrAfter($offset))->toBe(strpos($value, $needle, $offset));
    }
});

it('exhaustively matches all short binary patterns including failure-link transitions', function (): void {
    $values = [''];
    for ($length = 1; $length <= 7; ++$length) {
        for ($bits = 0; $bits < (1 << $length); ++$bits) {
            $binary = str_pad(decbin($bits), $length, '0', STR_PAD_LEFT);
            $values[] = strtr($binary, ['0' => "\0", '1' => "\xFF"]);
        }
    }

    $needles = array_slice($values, 1, 30);
    $checks = 0;
    foreach ($values as $value) {
        foreach ($needles as $needle) {
            $cursor = new LiteralMatchCursor($value, $needle, 0);
            for ($offset = 0; $offset <= strlen($value); ++$offset) {
                $actual = $cursor->findAtOrAfter($offset);
                $expected = strpos($value, $needle, $offset);
                if ($actual !== $expected) {
                    throw new RuntimeException(sprintf(
                        'Mismatch: value=%s, needle=%s, offset=%d, expected=%s, actual=%s',
                        bin2hex($value), bin2hex($needle), $offset,
                        var_export($expected, true), var_export($actual, true),
                    ));
                }
                ++$checks;
            }
        }
    }

    expect($checks)->toBe(53790);
});

it('starts at the specified byte offset without matching an earlier prefix', function (): void {
    $value = 'aabaaabaaab';
    $needle = 'aaab';
    $cursor = new LiteralMatchCursor($value, $needle, 3);

    foreach ([3, 4, 5, 6, 8, 11] as $offset) {
        expect($cursor->findAtOrAfter($offset))->toBe(strpos($value, $needle, $offset));
    }
});

it('does not allocate the prefix table when the remaining range is shorter than the needle', function (): void {
    $value = str_repeat('a', 512_000);
    $needle = str_repeat('a', 256_000);
    $offset = strlen($value) - strlen($needle) + 1;

    // Warm up the class and measuring functions. Measure only the search,
    // not the test assertions, input allocation, or autoloading.
    expect((new LiteralMatchCursor('abab', 'ab', 0))->findAtOrAfter(0))->toBe(0);
    memory_reset_peak_usage();
    $before = memory_get_usage();
    $result = (new LiteralMatchCursor($value, $needle, $offset))->findAtOrAfter($offset);
    $allocated = memory_get_peak_usage() - $before;

    expect($result)->toBeFalse()
        // The rejected range must not incur an approximately 1 MB table.
        ->and($allocated)->toBeLessThan(128_000);
});

it('keeps the prefix table compact during an adversarial full scan', function (): void {
    $value = str_repeat('a', 512_000);
    $needle = str_repeat('a', 128_000) . 'b' . str_repeat('a', 128_000);

    expect((new LiteralMatchCursor('abab', 'ab', 0))->findAtOrAfter(0))->toBe(0);
    memory_reset_peak_usage();
    $before = memory_get_usage();
    $result = (new LiteralMatchCursor($value, $needle, 0))->findAtOrAfter(0);
    $allocated = memory_get_peak_usage() - $before;

    expect($result)->toBeFalse()
        // Four bytes per needle byte, plus generous VM/coverage bookkeeping.
        // An additional byte for each entry would exceed this budget.
        ->and($allocated)->toBeLessThan(4 * strlen($needle) + 128_000);
});

it('retains the high part of a failure link when a long repeated prefix mismatches', function (): void {
    // At the first mismatching byte, the correct failure link exceeds
    // 255. Losing its second byte skips the overlapping match at offset 1.
    foreach ([256, 300, 511, 512, 1024] as $length) {
        $needle = str_repeat('a', $length) . 'b';
        $value = 'a' . $needle . 'a' . $needle;
        $cursor = new LiteralMatchCursor($value, $needle, 0);

        expect($cursor->findAtOrAfter(0))->toBe(1)
            ->and($cursor->findAtOrAfter(2))->toBe($length + 3)
            ->and($cursor->findAtOrAfter($length + 4))->toBeFalse();
    }
});
