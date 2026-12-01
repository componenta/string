<?php

declare(strict_types=1);

use Componenta\String\LengthUnit;
use function Componenta\String\str_chunks;
use function Componenta\String\str_slice;
use function Componenta\String\str_truncate;

it('returns empty ranges and whole strings without changing their bytes', function (): void {
    $value = "e\u{0301}é👩🏽‍💻\0\r\n";
    foreach (LengthUnit::cases() as $unit) {
        expect(str_slice($value, 1, 0, $unit))->toBe('')
            ->and(str_slice($value, 0, PHP_INT_MAX, $unit))->toBe($value)
            ->and(str_chunks($value, PHP_INT_MAX, $unit))->toBe([$value])
            ->and(str_chunks('', PHP_INT_MAX, $unit))->toBe([])
            ->and(str_truncate($value, 0, unit: $unit))->toBe('')
            ->and(str_truncate($value, PHP_INT_MAX, unit: $unit))->toBe($value);
    }
});

it('still validates Unicode inputs and suffixes when the result is known from byte lengths', function (): void {
    foreach ([LengthUnit::CodePoint, LengthUnit::Grapheme] as $unit) {
        expect(fn() => str_slice("\xFF", 0, 0, $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_slice("\xFF", 0, PHP_INT_MAX, $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_chunks("\xFF", PHP_INT_MAX, $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_truncate("\xFF", PHP_INT_MAX, unit: $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_truncate("\xFF", 0, unit: $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_truncate('ok', PHP_INT_MAX, "\xFF", $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_truncate('ok', 0, "\xFF", $unit))->toThrow(InvalidArgumentException::class);
    }
});

it('avoids large temporary strings on empty and whole-range grapheme operations', function (): void {
    $value = str_repeat("e\u{0301}", 200_000);
    // Warm up the public functions and their lazy-loaded implementation.
    str_slice('é', 0, 1);
    str_chunks('é', 2);
    str_truncate('é', 0);

    foreach ([
        [static fn() => str_slice($value, 1, 0), ''],
        [static fn() => str_slice($value, 0, PHP_INT_MAX), $value],
        [static fn() => str_chunks($value, PHP_INT_MAX), [$value]],
        [static fn() => str_truncate($value, 0), ''],
        [static fn() => str_truncate($value, PHP_INT_MAX), $value],
    ] as [$operation, $expected]) {
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $actual = $operation();
        $allocated = memory_get_peak_usage() - $before;

        expect($actual)->toBe($expected)
            // Enough for normal PHP/coverage overhead, much less than
            // an extra copy or the UTF-16 conversion of this 600 KB input.
            ->and($allocated)->toBeLessThan(256_000);
    }
});
