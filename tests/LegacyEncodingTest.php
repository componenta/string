<?php

declare(strict_types=1);

use function Componenta\String\str_convert_encoding;

// Independent single-byte mapping tables, cross-checked against Python's
// standard codecs. Undefined Windows code-page positions are deliberately
// omitted: native libraries can disagree on their treatment.
dataset('legacy mapping tables', [
    'ASCII' => ['ASCII', ''],
    'Latin-1' => ['ISO-8859-1', implode(' ', array_map(
        static fn(int $point): string => sprintf('%04X', $point),
        range(0x80, 0xFF),
    ))],
    'Windows-1251' => ['CP1251', '
        0402 0403 201A 0453 201E 2026 2020 2021 20AC 2030 0409 2039 040A 040C 040B 040F
        0452 2018 2019 201C 201D 2022 2013 2014 ---- 2122 0459 203A 045A 045C 045B 045F
        00A0 040E 045E 0408 00A4 0490 00A6 00A7 0401 00A9 0404 00AB 00AC 00AD 00AE 0407
        00B0 00B1 0406 0456 0491 00B5 00B6 00B7 0451 2116 0454 00BB 0458 0405 0455 0457
        0410 0411 0412 0413 0414 0415 0416 0417 0418 0419 041A 041B 041C 041D 041E 041F
        0420 0421 0422 0423 0424 0425 0426 0427 0428 0429 042A 042B 042C 042D 042E 042F
        0430 0431 0432 0433 0434 0435 0436 0437 0438 0439 043A 043B 043C 043D 043E 043F
        0440 0441 0442 0443 0444 0445 0446 0447 0448 0449 044A 044B 044C 044D 044E 044F
    '],
    'Windows-1252' => ['CP1252', '
        20AC ---- 201A 0192 201E 2026 2020 2021 02C6 2030 0160 2039 0152 ---- 017D ----
        ---- 2018 2019 201C 201D 2022 2013 2014 02DC 2122 0161 203A 0153 ---- 017E 0178
        00A0 00A1 00A2 00A3 00A4 00A5 00A6 00A7 00A8 00A9 00AA 00AB 00AC 00AD 00AE 00AF
        00B0 00B1 00B2 00B3 00B4 00B5 00B6 00B7 00B8 00B9 00BA 00BB 00BC 00BD 00BE 00BF
        00C0 00C1 00C2 00C3 00C4 00C5 00C6 00C7 00C8 00C9 00CA 00CB 00CC 00CD 00CE 00CF
        00D0 00D1 00D2 00D3 00D4 00D5 00D6 00D7 00D8 00D9 00DA 00DB 00DC 00DD 00DE 00DF
        00E0 00E1 00E2 00E3 00E4 00E5 00E6 00E7 00E8 00E9 00EA 00EB 00EC 00ED 00EE 00EF
        00F0 00F1 00F2 00F3 00F4 00F5 00F6 00F7 00F8 00F9 00FA 00FB 00FC 00FD 00FE 00FF
    '],
    'KOI8-R' => ['KOI8-R', '
        2500 2502 250C 2510 2514 2518 251C 2524 252C 2534 253C 2580 2584 2588 258C 2590
        2591 2592 2593 2320 25A0 2219 221A 2248 2264 2265 00A0 2321 00B0 00B2 00B7 00F7
        2550 2551 2552 0451 2553 2554 2555 2556 2557 2558 2559 255A 255B 255C 255D 255E
        255F 2560 2561 0401 2562 2563 2564 2565 2566 2567 2568 2569 256A 256B 256C 00A9
        044E 0430 0431 0446 0434 0435 0444 0433 0445 0438 0439 043A 043B 043C 043D 043E
        043F 044F 0440 0441 0442 0443 0436 0432 044C 044B 0437 0448 044D 0449 0447 044A
        042E 0410 0411 0426 0414 0415 0424 0413 0425 0418 0419 041A 041B 041C 041D 041E
        041F 042F 0420 0421 0422 0423 0416 0412 042C 042B 0417 0428 042D 0429 0427 042A
    '],
]);

it('matches every defined byte of common legacy encodings independently of native mappings', function (string $encoding, string $table): void {
    $mapping = [];
    foreach (range(0, 0x7F) as $byte) {
        $mapping[$byte] = $byte;
    }

    if ($table !== '') {
        $upper = preg_split('/\s+/', trim($table));
        expect($upper)->toHaveCount(128);
        foreach ($upper as $index => $hex) {
            if ($hex !== '----') {
                $mapping[$index + 0x80] = hexdec($hex);
            }
        }
    }

    $bytes = '';
    $text = '';
    foreach ($mapping as $byte => $point) {
        $encoded = chr($byte);
        $expected = mb_chr($point, 'UTF-8');
        expect(str_convert_encoding($encoded, $encoding, 'UTF-8'))->toBe($expected)
            ->and(str_convert_encoding($expected, 'UTF-8', $encoding))->toBe($encoded);
        $bytes .= $encoded;
        $text .= $expected;
    }

    // Test a multi-character payload as well, including the leading NUL.
    expect(str_convert_encoding($bytes, $encoding, 'UTF-8'))->toBe($text)
        ->and(str_convert_encoding($text, 'UTF-8', $encoding))->toBe($bytes)
        ->and(str_convert_encoding($bytes, $encoding, $encoding))->toBe($bytes)
        ->and(str_convert_encoding('', 'UTF-8', $encoding))->toBe('')
        ->and(str_convert_encoding('', $encoding, 'UTF-8'))->toBe('');
})->with('legacy mapping tables');

it('rejects every non-ASCII byte and every Latin-1 scalar outside ASCII', function (): void {
    for ($point = 0x80; $point <= 0xFF; ++$point) {
        $byte = chr($point);
        $text = mb_chr($point, 'UTF-8');

        expect(fn() => str_convert_encoding($byte, 'ASCII', 'UTF-8'))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_convert_encoding($byte, 'ASCII', 'ASCII'))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_convert_encoding($text, 'UTF-8', 'ASCII'))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_convert_encoding($byte, 'ISO-8859-1', 'ASCII'))
            ->toThrow(InvalidArgumentException::class);
    }
});

it('preserves exact Cyrillic and Latin characters across legacy-to-legacy conversions', function (): void {
    $cp1251 = "\0\xCF\xF0\xE8\xE2\xE5\xF2\x20\xA8\xB8\x21";
    $koi8 = "\0\xF0\xD2\xC9\xD7\xC5\xD4\x20\xB3\xA3\x21";
    expect(str_convert_encoding($cp1251, 'CP1251', 'KOI8-R'))->toBe($koi8)
        ->and(str_convert_encoding($koi8, 'KOI8-R', 'CP1251'))->toBe($cp1251)
        ->and(str_convert_encoding("\xE9\xFF\0", 'ISO-8859-1', 'CP1252'))->toBe("\xE9\xFF\0")
        ->and(str_convert_encoding("\xE9\xFF\0", 'CP1252', 'ISO-8859-1'))->toBe("\xE9\xFF\0")
        ->and(fn() => str_convert_encoding("\x80", 'CP1252', 'ISO-8859-1'))
        ->toThrow(InvalidArgumentException::class);
});
