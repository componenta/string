<?php

declare(strict_types=1);

use function Componenta\String\str_convert_encoding;
use function Componenta\String\str_is_utf8;

require dirname(__DIR__) . '/vendor/autoload.php';

// Byte grammar from Unicode Core Specification 3.9.3, Table 3-7, and
// RFC 3629 section 4. Deliberately no /u modifier or mbstring calls in
// the oracle: every allowed byte range is stated explicitly.
const UTF8_GRAMMAR = '~\A(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE-\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})*\z~D';

function verifyUtf8(string $value): bool
{
    $match = preg_match(UTF8_GRAMMAR, $value);
    if ($match === false) {
        throw new RuntimeException('Independent UTF-8 byte grammar failed.');
    }

    $expected = $match === 1;
    if (str_is_utf8($value) !== $expected) {
        throw new RuntimeException('UTF-8 validity mismatch: ' . bin2hex($value));
    }

    try {
        $result = str_convert_encoding($value, 'UTF-8', 'UTF-8');
    } catch (InvalidArgumentException $exception) {
        if ($expected) {
            throw new RuntimeException('Valid UTF-8 rejected: ' . bin2hex($value), previous: $exception);
        }

        return false;
    }

    if (!$expected || $result !== $value) {
        throw new RuntimeException('UTF-8 identity conversion mismatch: ' . bin2hex($value));
    }

    return true;
}

/** @return Generator<int, string> */
function utf8Cases(): Generator
{
    yield '';
    // Exhaust every possible one- and two-byte sequence, not merely
    // selected lead bytes.
    for ($first = 0; $first <= 0xFF; ++$first) {
        yield chr($first);
        for ($second = 0; $second <= 0xFF; ++$second) {
            yield pack('C2', $first, $second);
        }
    }

    // Every first byte and all relevant class boundaries in subsequent
    // positions, including valid ASCII strings, bad continuation bytes,
    // interrupted and truncated sequences and forbidden leading bytes.
    $boundary = [0x00, 0x7F, 0x80, 0x8F, 0x90, 0x9F, 0xA0, 0xBF, 0xC0, 0xFF];
    for ($first = 0; $first <= 0xFF; ++$first) {
        foreach ($boundary as $second) {
            foreach ($boundary as $third) {
                yield pack('C3', $first, $second, $third);
                foreach ($boundary as $fourth) {
                    yield pack('C4', $first, $second, $third, $fourth);
                }
            }
        }
    }

    // Exhaust every nominal three-byte overlong encoding and every
    // UTF-8 encoding of a surrogate (both are forbidden).
    foreach ([[0xE0, 0x80, 0x9F], [0xED, 0xA0, 0xBF]] as [$first, $min, $max]) {
        for ($second = $min; $second <= $max; ++$second) {
            for ($third = 0x80; $third <= 0xBF; ++$third) {
                yield pack('C3', $first, $second, $third);
            }
        }
    }

    // Exhaust every nominal four-byte overlong sequence and the
    // out-of-range values encoded with an F4 lead byte.
    foreach ([[0xF0, 0x80, 0x8F], [0xF4, 0x90, 0xBF]] as [$first, $min, $max]) {
        for ($second = $min; $second <= $max; ++$second) {
            for ($third = 0x80; $third <= 0xBF; ++$third) {
                for ($fourth = 0x80; $fourth <= 0xBF; ++$fourth) {
                    yield pack('C4', $first, $second, $third, $fourth);
                }
            }
        }
    }

    // A malformed sequence embedded inside otherwise valid text must
    // not be silently ignored, repaired, or accepted up to a NUL byte.
    foreach ([
        "\x80", "\xC0\x80", "\xC2", "\xE0\x9F\x80", "\xED\xA0\x80",
        "\xF0\x8F\xBF\xBF", "\xF4\x90\x80\x80", "\xF5\x80\x80\x80",
        "\xF8\x88\x80\x80\x80", "\xFC\x84\x80\x80\x80\x80", "\xFE", "\xFF",
    ] as $invalid) {
        yield "A\0" . $invalid . "é";
        yield "\u{10FFFF}" . $invalid;
        yield $invalid . "\0A";
    }
}

$valid = 0;
$invalid = 0;
foreach (utf8Cases() as $value) {
    if (verifyUtf8($value)) {
        ++$valid;
    } else {
        ++$invalid;
    }
}

printf("UTF-8 validity: %d valid and %d invalid generated cases; %d validity/identity checks passed.\n",
    $valid, $invalid, 2 * ($valid + $invalid));

function rejectEncoding(string $value, string $from): int
{
    // Reject invalid input both when decoding and when the requested
    // encoding is identical to the source.
    foreach (['UTF-8', $from] as $to) {
        try {
            str_convert_encoding($value, $from, $to);
        } catch (InvalidArgumentException) {
            continue;
        }

        throw new RuntimeException(sprintf('Malformed %s input accepted for %s: %s.', $from, $to, bin2hex($value)));
    }

    return 2;
}

$checks = 0;
foreach (['UTF-16BE' => 'n', 'UTF-16LE' => 'v'] as $encoding => $format) {
    for ($surrogate = 0xD800; $surrogate <= 0xDFFF; ++$surrogate) {
        $unit = pack($format, $surrogate);
        $a = pack($format, 0x41);
        $sameKind = pack($format, $surrogate < 0xDC00 ? 0xD800 : 0xDC00);
        foreach ([$unit, $unit . $a, $a . $unit, $unit . $sameKind, $a . $unit . $a] as $value) {
            $checks += rejectEncoding($value, $encoding);
        }
    }

    foreach (["\0", "\xFF", pack($format, 0x41) . "\x00"] as $value) {
        $checks += rejectEncoding($value, $encoding);
    }
}
foreach (['UTF-32BE' => 'N', 'UTF-32LE' => 'V'] as $encoding => $format) {
    for ($point = 0xD800; $point <= 0xDFFF; ++$point) {
        $unit = pack($format, $point);
        $checks += rejectEncoding($unit, $encoding);
        $checks += rejectEncoding(pack($format, 0x41) . $unit, $encoding);
    }
    for ($point = 0x110000; $point <= 0x1100FF; ++$point) {
        $checks += rejectEncoding(pack($format, $point), $encoding);
    }
    // Pack the 0x80000000 and 0xFFFFFFFF bit patterns as signed integers even on 32-bit PHP.
    foreach ([0x1FFFFF, 0x200000, 0x7FFFFFFF, ~0x7FFFFFFF, -1] as $point) {
        $checks += rejectEncoding(pack($format, $point), $encoding);
    }
    foreach (["\0", "\0\0", "\0\0\0", pack($format, 0x41) . "\0"] as $value) {
        $checks += rejectEncoding($value, $encoding);
    }
}

// Generic encodings must apply the same checks after consuming their
// transport signature, including malformed suffixes and surrogate pairs
// forbidden by UCS-2.
foreach ([
    ["\xFE\xFF\xD8\x00", 'UTF-16'],
    ["\xFF\xFE\x00\xD8", 'UTF-16'],
    ["\xFE\xFF\x00", 'UTF-16'],
    ["\x00\x00\xFE\xFF\x00\x11\x00\x00", 'UTF-32'],
    ["\xFF\xFE\x00\x00\x00\xD8\x00\x00", 'UTF-32'],
    ["\xFE\xFF\xD8\x00\xDC\x00", 'UCS-2'],
    ["\xFF\xFE\x00\xD8\x00\xDC", 'UCS-2'],
    ["\x00\x00\xFE\xFF\x00\x11\x00\x00", 'UCS-4'],
] as [$value, $encoding]) {
    $checks += rejectEncoding($value, $encoding);
}

printf("Malformed UTF-16/32 and UCS inputs: %d rejection checks passed.\n", $checks);
