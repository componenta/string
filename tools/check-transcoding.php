<?php

declare(strict_types=1);

use function Componenta\String\str_convert_encoding;

require dirname(__DIR__) . '/vendor/autoload.php';

$checks = 0;
$scalars = 0;
$utf8 = '';
$utf16le = '';
$utf16be = '';
$utf32le = '';
$utf32be = '';

function verifyChunk(string $utf8, array $expected): int
{
    $checks = 0;
    foreach ($expected as $encoding => $bytes) {
        if (str_convert_encoding($utf8, 'UTF-8', $encoding) !== $bytes) {
            throw new RuntimeException('UTF-8 to ' . $encoding . ' does not match the scalar oracle.');
        }

        if (str_convert_encoding($bytes, $encoding, 'UTF-8') !== $utf8) {
            throw new RuntimeException($encoding . ' to UTF-8 does not match the scalar oracle.');
        }

        $checks += 2;
    }

    foreach ([
        ['UTF-16', "\xFE\xFF", "\xFF\xFE", 'UTF-16BE', 'UTF-16LE'],
        ['UTF-32', "\x00\x00\xFE\xFF", "\xFF\xFE\x00\x00", 'UTF-32BE', 'UTF-32LE'],
    ] as [$generic, $beBom, $leBom, $be, $le]) {
        if (str_convert_encoding($utf8, 'UTF-8', $generic) !== $beBom . $expected[$be]
            || str_convert_encoding($beBom . $expected[$be], $generic, 'UTF-8') !== $utf8
            || str_convert_encoding($leBom . $expected[$le], $generic, 'UTF-8') !== $utf8) {
            throw new RuntimeException('Incorrect BOM processing for ' . $generic);
        }

        // Without BOM, a leading FEFF/FFFE can be a transport signature.
        // Explicit byte order is required for that ambiguous representation.
        if (!str_starts_with($expected[$be], $beBom) && !str_starts_with($expected[$be], $leBom)) {
            if (str_convert_encoding($expected[$be], $generic, 'UTF-8') !== $utf8) {
                throw new RuntimeException('Incorrect default byte order for ' . $generic);
            }
            ++$checks;
        }
        $checks += 3;
    }

    return $checks;
}

// An independent UTF-16/32 byte oracle: code units are constructed directly,
// not by converting with iconv or mb_convert_encoding.
for ($point = 0; $point <= 0x10FFFF; ++$point) {
    if ($point >= 0xD800 && $point <= 0xDFFF) {
        continue;
    }

    $utf8 .= mb_chr($point, 'UTF-8');
    $utf32le .= pack('V', $point);
    $utf32be .= pack('N', $point);
    if ($point < 0x10000) {
        $utf16le .= pack('v', $point);
        $utf16be .= pack('n', $point);
    } else {
        $offset = $point - 0x10000;
        $high = 0xD800 + ($offset >> 10);
        $low = 0xDC00 + ($offset & 0x3FF);
        $utf16le .= pack('v2', $high, $low);
        $utf16be .= pack('n2', $high, $low);
    }

    ++$scalars;
    if ($scalars % 4096 === 0 || $point === 0x10FFFF) {
        $checks += verifyChunk($utf8, [
            'UTF-16LE' => $utf16le,
            'UTF-16BE' => $utf16be,
            'UTF-32LE' => $utf32le,
            'UTF-32BE' => $utf32be,
        ]);
        $utf8 = $utf16le = $utf16be = $utf32le = $utf32be = '';
    }
}

printf("Unicode transcoding: %d scalar values, %d batched bidirectional checks passed.\n", $scalars, $checks);


// UCS-2 differs from UTF-16 only in its scalar repertoire. Verify all
// representable BMP scalars using the direct code-unit oracle; old native
// libiconv versions must not silently broaden UCS-2 to UTF-16.
$bmpScalars = 0;
$bmpChecks = 0;
$utf8 = $be = $le = '';
for ($point = 0; $point <= 0xFFFF; ++$point) {
    if ($point >= 0xD800 && $point <= 0xDFFF) {
        continue;
    }

    $utf8 .= mb_chr($point, 'UTF-8');
    $be .= pack('n', $point);
    $le .= pack('v', $point);
    ++$bmpScalars;
    if ($bmpScalars % 4096 === 0 || $point === 0xFFFF) {
        foreach ([
            ['UCS-2BE', $be],
            ['UCS-2LE', $le],
            ['UCS-2', "\xFE\xFF" . $be],
        ] as [$encoding, $expected]) {
            if (str_convert_encoding($utf8, 'UTF-8', $encoding) !== $expected
                || str_convert_encoding($expected, $encoding, 'UTF-8') !== $utf8) {
                throw new RuntimeException('UCS-2 scalar oracle mismatch for ' . $encoding);
            }
            $bmpChecks += 2;
        }
        $utf8 = $be = $le = '';
    }
}

printf("UCS-2: %d BMP scalars, %d batched bidirectional checks passed.\n", $bmpScalars, $bmpChecks);
