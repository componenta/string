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

it('clamps ranges beyond the Unicode unit count and preserves null length', function (): void {
    $value = "👩🏽‍💻é";
    expect(str_slice($value, 3))->toBe('')
        ->and(str_slice($value, 1))->toBe('é')
        ->and(str_slice($value, 0, 0))->toBe('')
        ->and(str_slice($value, 8, unit: LengthUnit::CodePoint))->toBe('')
        ->and(str_slice($value, 1, unit: LengthUnit::CodePoint))->toBe('🏽‍💻é')
        ->and(str_slice($value, 1, unit: LengthUnit::Byte))->toBe(substr($value, 1));
});

it('searches ASCII including NUL and preserves CRLF as a single grapheme', function (): void {
    expect(str_position("a\0b\0c", "\0", 2))->toBe(3)
        ->and(str_position("a\r\nb\nc", "\n"))->toBe(3)
        ->and(str_position("a\r\nb\nc", "\r\n"))->toBe(1)
        ->and(str_position("a\r\nb\nc", 'b', 2))->toBe(2)
        ->and(str_position("a\r\nb\nc", 'b', 3))->toBeNull()
        ->and(str_position("\r\n", '', 1))->toBe(1)
        ->and(str_position("\r\n", '', 2))->toBeNull()
        ->and(str_position("\r\n", "\n"))->toBeNull();
});

it('finds literal matches after unequal-width graphemes at nonzero offsets', function (): void {
    $value = "👩🏽‍💻aéz";
    expect(str_position($value, 'a', 1))->toBe(1)
        ->and(str_position($value, 'é', 2))->toBe(2)
        ->and(str_position($value, 'a', 2))->toBeNull()
        ->and(str_position($value, 'z', 3))->toBe(3)
        ->and(str_position($value, 'z', 5))->toBeNull();
});

it('rejects repeated partial grapheme matches without skipping valid overlaps', function (): void {
    $pair = '🇸🇪';
    $value = str_repeat($pair, 512) . '🇸';
    expect(str_position($value, '🇸'))->toBe(512)
        ->and(str_position($value, '🇪'))->toBeNull()
        ->and(str_position($value, '🇸', 256))->toBe(512)
        ->and(str_position(str_repeat("a\u{0301}", 512) . 'a', 'a'))->toBe(512)
        ->and(str_position(str_repeat("\r\n", 512) . "\r", "\r"))->toBe(512)
        ->and(str_position("a\u{0301}aaaa", 'aa'))->toBe(1)
        ->and(str_position("a\u{0301}\u{0301}", "\u{0301}"))->toBeNull();
});

it('agrees with an exhaustive explicit grapheme-boundary search oracle for all small cases', function (): void {
    $alphabet = ['a', 'b', "\u{0301}", "\r", "\n", '🇸', '🇪', '👩', "\u{200D}", '💻'];
    $needles = ['', 'a', 'b', "\u{0301}", "a\u{0301}", "\r", "\n", "\r\n", '🇸', '🇪', '🇸🇪', '👩‍💻'];
    $inputs = [''];
    foreach ($alphabet as $a) {
        $inputs[] = $a;
        foreach ($alphabet as $b) {
            $inputs[] = $a . $b;
            foreach (['a', "\u{0301}", '🇸', '💻'] as $c) {
                $inputs[] = $a . $b . $c;
            }
        }
    }

    foreach ($inputs as $value) {
        // Independently enumerate literal byte ranges using ICU segmentation.
        // The separate UAX #29 conformance runner validates the segmenter.
        $clusters = str_chunks($value);
        $boundaries = [0];
        foreach ($clusters as $cluster) {
            $boundaries[] = end($boundaries) + strlen($cluster);
        }

        foreach ($needles as $needle) {
            for ($offset = 0; $offset <= count($clusters) + 1; ++$offset) {
                $expected = null;
                for ($index = $offset; $index < count($boundaries); ++$index) {
                    $start = $boundaries[$index];
                    if (in_array($start + strlen($needle), $boundaries, true)
                        && substr($value, $start, strlen($needle)) === $needle) {
                        $expected = $index;
                        break;
                    }
                }
                $actual = str_position($value, $needle, $offset);
                if ($actual !== $expected) {
                    throw new RuntimeException(sprintf(
                        'Mismatch: input=%s needle=%s offset=%d expected=%s actual=%s',
                        bin2hex($value), bin2hex($needle), $offset,
                        var_export($expected, true), var_export($actual, true),
                    ));
                }
            }
        }
    }

    expect(count($inputs))->toBe(511);
});

it('searches after multibyte offsets in code-point mode without confusing bytes and points', function (): void {
    $value = "é👩aé👩b";
    expect(str_position($value, '👩', 2, LengthUnit::CodePoint))->toBe(4)
        ->and(str_position($value, 'é', 1, LengthUnit::CodePoint))->toBe(3)
        ->and(str_position($value, 'b', 5, LengthUnit::CodePoint))->toBe(5)
        ->and(str_position($value, 'b', 6, LengthUnit::CodePoint))->toBeNull()
        ->and(str_position($value, 'b', 7, LengthUnit::CodePoint))->toBeNull()
        ->and(str_position($value, 'a', 1, LengthUnit::CodePoint))->toBe(2);
});

it('finds matches whose next eligible start boundary skips several false byte matches', function (): void {
    $value = "a\u{0301}\u{0301}\u{0301}x\u{0301}\u{0301}a";
    expect(str_position($value, 'a'))->toBe(2)
        ->and(str_position($value, "\u{0301}"))->toBeNull()
        ->and(str_position("a\u{0301}x\u{0301}xa", 'xa'))->toBe(2)
        ->and(str_position("a\u{0301}ba\u{0301}ab", 'ab'))->toBe(3);
});

it('continues past multiple interior matches before a standalone combining mark', function (): void {
    $value = "a\u{0301}b\u{0301}c\u{0301}\n\u{0301}";
    expect(str_position($value, "\u{0301}"))->toBe(4)
        ->and(str_position($value, "\u{0301}", 2))->toBe(4)
        ->and(str_position($value, "\u{0301}", 5))->toBeNull();
});

it('finds or rejects long overlapping literal matches without losing grapheme boundaries', function (): void {
    $part = "a\u{0301}";
    $needle = str_repeat($part, 512) . 'a';
    $value = str_repeat($part, 1024);

    expect(str_position($value, $needle))->toBeNull()
        ->and(str_position($value . 'a', $needle))->toBe(512)
        ->and(str_position($value . 'a', $needle, 512))->toBe(512)
        ->and(str_position($value . 'a', $needle, 513))->toBeNull()
        ->and(str_position("👩🏽‍💻" . $value . 'a', $needle))->toBe(513);
});

it('preserves long literal matches and offsets in every public length unit', function (): void {
    $needle = str_repeat('é', 40) . 'b';
    $prefix = str_repeat('é', 100) . 'x';
    $value = $prefix . $needle . 'x' . $needle;

    foreach (LengthUnit::cases() as $unit) {
        $first = str_length($prefix, $unit);
        $last = str_length($prefix . $needle . 'x', $unit);
        expect(str_position($value, $needle, unit: $unit))->toBe($first)
            ->and(str_position($value, $needle, $first + 1, $unit))->toBe($last)
            ->and(str_position($value, $needle, $last + 1, $unit))->toBeNull()
            ->and(str_position(str_repeat('é', 2000), $needle, unit: $unit))->toBeNull()
            ->and(str_position('é', $needle, unit: $unit))->toBeNull();
    }
});

it('honors code-point offsets even when the initial grapheme is not a single code point', function (): void {
    foreach (['é', str_repeat('é', 40) . 'b'] as $needle) {
        expect(str_position($needle, $needle, 0, LengthUnit::CodePoint))->toBe(0)
            ->and(str_position('x' . $needle, $needle, 1, LengthUnit::CodePoint))->toBe(1)
            ->and(str_position($needle . 'x', $needle, 1, LengthUnit::CodePoint))->toBeNull()
            ->and(str_position("e\u{0301}" . $needle, $needle, 0, LengthUnit::CodePoint))->toBe(2)
            ->and(str_position("e\u{0301}" . $needle, $needle, 2, LengthUnit::CodePoint))->toBe(2)
            ->and(str_position("e\u{0301}" . $needle, $needle, 0, LengthUnit::Grapheme))->toBe(1)
            ->and(str_position("👩🏽‍💻" . $needle, $needle, 4, LengthUnit::CodePoint))->toBe(4);
    }
});
