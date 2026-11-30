<?php

declare(strict_types=1);

use Componenta\String\ComparisonMode;
use function Componenta\String\str_collapse_whitespace;
use function Componenta\String\str_equals;
use function Componenta\String\str_lines;
use function Componenta\String\str_normalize_line_endings;

require dirname(__DIR__) . '/vendor/autoload.php';

// Unicode 17.0 PropList.txt, White_Space (25 scalars). Use the explicit
// property ranges, not the production PCRE expression or ICU categories.
// https://www.unicode.org/Public/17.0.0/ucd/PropList.txt
$whiteSpace = array_fill_keys([
    ...range(0x0009, 0x000D), 0x0020, 0x0085, 0x00A0, 0x1680,
    ...range(0x2000, 0x200A), 0x2028, 0x2029, 0x202F, 0x205F, 0x3000,
], true);

// The public hard-line-ending contract, including an already normalized LF.
$lineEndings = array_fill_keys([0x000A, 0x000B, 0x000C, 0x000D, 0x0085, 0x2028, 0x2029], true);

// Construct the UTF-8 bytes directly, independently of mb_chr and iconv.
// The loop only passes Unicode scalar values.
function scalarBytes(int $point): string
{
    return match (true) {
        $point < 0x80 => chr($point),
        $point < 0x800 => pack('C2', 0xC0 | ($point >> 6), 0x80 | ($point & 0x3F)),
        $point < 0x10000 => pack('C3', 0xE0 | ($point >> 12), 0x80 | (($point >> 6) & 0x3F), 0x80 | ($point & 0x3F)),
        default => pack('C4', 0xF0 | ($point >> 18), 0x80 | (($point >> 12) & 0x3F), 0x80 | (($point >> 6) & 0x3F), 0x80 | ($point & 0x3F)),
    };
}

$scalars = 0;
for ($point = 0; $point <= 0x10FFFF; ++$point) {
    if ($point >= 0xD800 && $point <= 0xDFFF) {
        continue;
    }

    $value = scalarBytes($point);
    $space = isset($whiteSpace[$point]);
    $line = isset($lineEndings[$point]);

    if (str_collapse_whitespace($value, false) !== ($space ? ' ' : $value)
        || str_collapse_whitespace($value) !== ($space ? '' : $value)) {
        throw new RuntimeException(sprintf('Whitespace mismatch at U+%04X.', $point));
    }

    if (str_normalize_line_endings($value) !== ($line ? "\n" : $value)
        || str_lines($value) !== ($line ? ['', ''] : [$value])) {
        throw new RuntimeException(sprintf('Hard line ending mismatch at U+%04X.', $point));
    }

    ++$scalars;
}

printf("Text contracts: %d scalar values, %d whitespace and hard-line-ending checks passed.\n", $scalars, 4 * $scalars);

// Exercise runs rather than only singleton properties. Every ordered pair
// of whitespace scalars is tested between, before and after real text.
$spacePairs = 0;
foreach (array_keys($whiteSpace) as $first) {
    foreach (array_keys($whiteSpace) as $second) {
        $run = scalarBytes($first) . scalarBytes($second);
        $value = $run . 'A' . $run . 'B' . $run;
        if (str_collapse_whitespace($value) !== 'A B'
            || str_collapse_whitespace($value, false) !== ' A B ') {
            throw new RuntimeException(sprintf('Whitespace run mismatch: U+%04X U+%04X.', $first, $second));
        }
        $spacePairs += 2;
    }
}

$linePairs = 0;
foreach (array_keys($lineEndings) as $first) {
    foreach (array_keys($lineEndings) as $second) {
        $value = scalarBytes($first) . scalarBytes($second);
        // CRLF is one line ending; all other pairs represent two.
        $count = $first === 0x000D && $second === 0x000A ? 1 : 2;
        if (str_normalize_line_endings($value) !== str_repeat("\n", $count)
            || str_lines($value) !== array_fill(0, $count + 1, '')) {
            throw new RuntimeException(sprintf('Hard line ending pair mismatch: U+%04X U+%04X.', $first, $second));
        }
        $linePairs += 2;
    }
}

printf("Whitespace and hard-line-ending runs: %d checks passed.\n", $spacePairs + $linePairs);

// ASCII-caseless equality is explicitly binary-safe. No Unicode folding
// or locale-sensitive comparisons enter the oracle.
$bytePairs = 0;
$foldAscii = static fn(int $byte): int => $byte >= 0x41 && $byte <= 0x5A ? $byte + 0x20 : $byte;
for ($first = 0; $first <= 0xFF; ++$first) {
    for ($second = 0; $second <= 0xFF; ++$second) {
        $left = chr($first);
        $right = chr($second);
        $exact = $first === $second;
        $caseless = $foldAscii($first) === $foldAscii($second);
        if (str_equals($left, $right, ComparisonMode::Exact) !== $exact
            || str_equals($left, $right, ComparisonMode::AsciiCaseless) !== $caseless
            || str_equals("X\0" . $left, "x\0" . $right, ComparisonMode::AsciiCaseless) !== $caseless) {
            throw new RuntimeException(sprintf('Binary comparison mismatch: %02X %02X.', $first, $second));
        }
        ++$bytePairs;
    }
}

printf("Binary equality: %d byte pairs, %d exact/ASCII-caseless checks passed.\n", $bytePairs, 3 * $bytePairs);
