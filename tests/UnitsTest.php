<?php

declare(strict_types=1);

use Componenta\String\LengthUnit;
use function Componenta\String\str_chunks;
use function Componenta\String\str_is_utf8;
use function Componenta\String\str_length;
use function Componenta\String\str_position;
use function Componenta\String\str_slice;

dataset('units', [
    'ASCII' => ['abc', 3, 3, 3],
    'Cyrillic' => ['Привет', 12, 6, 6],
    'decomposed' => ["e\u{0301}", 3, 2, 1],
    'family' => ['👨‍👩‍👧‍👦', 25, 7, 1],
    'regional indicators' => ['🇸🇪🇷🇺', 16, 4, 2],
    'CRLF' => ["a\r\nb", 4, 4, 3],
    'variation selector' => ["✈\u{FE0F}", 6, 2, 1],
    'empty' => ['', 0, 0, 0],
]);

it('counts explicit units', function (string $value, int $bytes, int $points, int $graphemes): void {
    expect(str_length($value, LengthUnit::Byte))->toBe($bytes)
        ->and(str_length($value, LengthUnit::CodePoint))->toBe($points)
        ->and(str_length($value, LengthUnit::Grapheme))->toBe($graphemes);
})->with('units');

it('accepts arbitrary bytes in byte mode', function (): void {
    $value = "\xFF\x00\xC0";
    expect(str_is_utf8($value))->toBeFalse()
        ->and(str_length($value, LengthUnit::Byte))->toBe(3)
        ->and(str_slice($value, 1, 2, LengthUnit::Byte))->toBe("\x00\xC0")
        ->and(str_chunks($value, 2, LengthUnit::Byte))->toBe(["\xFF\x00", "\xC0"])
        ->and(str_position($value, "\x00", unit: LengthUnit::Byte))->toBe(1);
});

it('rejects invalid UTF-8 before all Unicode operations', function (string $value): void {
    expect(str_is_utf8($value))->toBeFalse();
    foreach ([LengthUnit::CodePoint, LengthUnit::Grapheme] as $unit) {
        expect(fn() => str_length($value, $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_slice($value, 0, 0, $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_chunks($value, 1, $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_position($value, '', unit: $unit))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_position('', $value, unit: $unit))->toThrow(InvalidArgumentException::class);
    }
})->with([
    'invalid leading byte' => "\xFF",
    'overlong' => "\xC0\xAF",
    'surrogate' => "\xED\xA0\x80",
    'above Unicode maximum' => "\xF4\x90\x80\x80",
    'truncated sequence' => "\xE2\x82",
]);

it('round trips chunks and slices by all units', function (string $value, int $bytes, int $points, int $graphemes): void {
    foreach (LengthUnit::cases() as $unit) {
        $length = match ($unit) {
            LengthUnit::Byte => $bytes,
            LengthUnit::CodePoint => $points,
            LengthUnit::Grapheme => $graphemes,
        };
        foreach ([1, 2, 3, PHP_INT_MAX] as $size) {
            $chunks = str_chunks($value, $size, $unit);
            expect(implode('', $chunks))->toBe($value);
            foreach ($chunks as $index => $chunk) {
                expect(str_slice($value, $index * $size, $size, $unit))->toBe($chunk)
                    ->and(str_length($chunk, $unit))->toBeLessThanOrEqual($size);
            }
        }
        expect(str_slice($value, $length, unit: $unit))->toBe('')
            ->and(str_slice($value, PHP_INT_MAX, unit: $unit))->toBe('')
            ->and(str_slice($value, 0, PHP_INT_MAX, $unit))->toBe($value)
            ->and(str_slice($value, 0, 0, $unit))->toBe('');
    }
})->with('units');

it('extracts whole graphemes and code points independently', function (): void {
    $value = "a👩🏽‍💻e\u{0301}z";
    expect(str_slice($value, 1, 1))->toBe('👩🏽‍💻')
        ->and(str_slice($value, 2, 1))->toBe("e\u{0301}")
        ->and(str_slice($value, 1, 1, LengthUnit::CodePoint))->toBe('👩')
        ->and(str_slice($value, 2, 1, LengthUnit::CodePoint))->toBe('🏽');
});

it('uses literal matches and explicit boundary semantics', function (): void {
    $value = "e\u{0301}é👩🏽‍💻👩";
    expect(str_position($value, 'é'))->toBe(1)
        ->and(str_position($value, 'e'))->toBeNull()
        ->and(str_position($value, 'e', unit: LengthUnit::CodePoint))->toBe(0)
        ->and(str_position($value, 'é', unit: LengthUnit::Byte))->toBe(3)
        ->and(str_position($value, '👩'))->toBe(3)
        ->and(str_position($value, '👩', unit: LengthUnit::CodePoint))->toBe(3)
        ->and(str_position($value, '🏽'))->toBeNull()
        ->and(str_position($value, "\u{0301}"))->toBeNull()
        ->and(str_position("✈\u{FE0F}✈", '✈'))->toBe(1)
        ->and(str_position('🇸🇪🇸', '🇸'))->toBe(1);
});

it('distinguishes zero, missing, empty needle and offset limits', function (): void {
    foreach (LengthUnit::cases() as $unit) {
        expect(str_position('abcabc', 'abc', unit: $unit))->toBe(0)
            ->and(str_position('abcabc', 'abc', 1, $unit))->toBe(3)
            ->and(str_position('abcabc', 'abc', 4, $unit))->toBeNull()
            ->and(str_position('abc', 'a', 3, $unit))->toBeNull()
            ->and(str_position('abc', '', 3, $unit))->toBe(3)
            ->and(str_position('abc', '', 4, $unit))->toBeNull()
            ->and(str_position('', '', unit: $unit))->toBe(0)
            ->and(str_position('', 'x', unit: $unit))->toBeNull()
            ->and(str_position('abc', 'a', PHP_INT_MAX, $unit))->toBeNull();
    }
});

it('rejects negative ranges and nonpositive chunks', function (): void {
    expect(fn() => str_slice('a', -1))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_slice('a', 0, -1))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_chunks('a', 0))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_position('a', 'a', -1))->toThrow(InvalidArgumentException::class);
});

it('does not depend on default mbstring encoding or locale for unit operations', function (): void {
    $oldEncoding = mb_internal_encoding();
    $oldLocale = Locale::getDefault();

    try {
        mb_internal_encoding('ISO-8859-1');
        foreach (['tr_TR', 'th_TH', 'en_US'] as $locale) {
            Locale::setDefault($locale);
            $value = "e\u{0301}👩🏽‍💻\r\n";
            expect(str_length($value))->toBe(3)
                ->and(str_length($value, LengthUnit::CodePoint))->toBe(8)
                ->and(str_chunks($value))->toBe(["e\u{0301}", '👩🏽‍💻', "\r\n"])
                ->and(str_slice($value, 1, 1))->toBe('👩🏽‍💻')
                ->and(str_position($value, '👩🏽‍💻'))->toBe(1)
                ->and(Locale::getDefault())->toBe($locale)
                ->and(mb_internal_encoding())->toBe('ISO-8859-1');
        }
    } finally {
        Locale::setDefault($oldLocale);
        mb_internal_encoding($oldEncoding);
    }
});

it('finds no match after the requested grapheme boundary', function (): void {
    expect(str_position("e\u{0301}x", 'e', 1))->toBeNull()
        ->and(str_position("e\u{0301}x", 'z'))->toBeNull()
        ->and(str_position('é', '', 1))->toBe(1)
        ->and(str_position('é', '', 2))->toBeNull();
});
