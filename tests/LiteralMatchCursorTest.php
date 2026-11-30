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
        $cursor = new LiteralMatchCursor($value, $needle);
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
        $cursor = new LiteralMatchCursor($value, $needle);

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
    $cursor = new LiteralMatchCursor($value, $needle);

    foreach ([0, 1, 3, 7, 9, 80011, 80012, strlen($value)] as $offset) {
        expect($cursor->findAtOrAfter($offset))->toBe(strpos($value, $needle, $offset));
    }
});
