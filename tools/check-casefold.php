<?php

declare(strict_types=1);

use Componenta\String\ComparisonMode;
use function Componenta\String\str_casefold;
use function Componenta\String\str_equals;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php tools/check-casefold.php CaseFolding.txt\n");
    exit(2);
}

// PHP 8.5's mbstring tables implement Unicode 17.0, independently of ICU.
if (PHP_VERSION_ID < 80500 || PHP_VERSION_ID >= 80600) {
    throw new RuntimeException('This case-folding fixture version is pinned to PHP 8.5.');
}

$handle = fopen($argv[1], 'rb');
if ($handle === false) {
    throw new RuntimeException('Unable to open case folding fixture.');
}

function scalar(string $hex): int
{
    if (preg_match('/\A[0-9A-Fa-f]{1,6}\z/D', $hex) !== 1) {
        throw new RuntimeException('Malformed scalar in case folding fixture.');
    }

    $point = (int) hexdec($hex);
    if ($point > 0x10FFFF || ($point >= 0xD800 && $point <= 0xDFFF)) {
        throw new RuntimeException('Non-scalar value in case folding fixture.');
    }

    return $point;
}

function utf8(int $point): string
{
    $result = mb_chr($point, 'UTF-8');
    if ($result === false) {
        throw new RuntimeException('Unable to encode fixture scalar.');
    }

    return $result;
}

/** @var array<int, string> $map */
$map = [];
try {
    $header = fgets($handle);
    if ($header === false || !str_contains($header, 'CaseFolding-17.0.0.txt')) {
        throw new RuntimeException('Expected CaseFolding-17.0.0.txt.');
    }

    while (($line = fgets($handle)) !== false) {
        $line = trim(explode('#', $line, 2)[0]);
        if ($line === '') {
            continue;
        }

        $fields = array_map(trim(...), explode(';', $line));
        if (count($fields) < 3 || !in_array($fields[1], ['C', 'F', 'S', 'T'], true)) {
            throw new RuntimeException('Malformed case folding fixture.');
        }

        // Default full folding uses Common + Full, not Simple or Turkic.
        if ($fields[1] !== 'C' && $fields[1] !== 'F') {
            continue;
        }

        $point = scalar($fields[0]);
        if (array_key_exists($point, $map)) {
            throw new RuntimeException('Duplicate full folding mapping.');
        }

        $map[$point] = '';
        foreach (explode(' ', $fields[2]) as $hex) {
            $map[$point] .= utf8(scalar($hex));
        }
    }

    if (!feof($handle)) {
        throw new RuntimeException('Incomplete case folding fixture read.');
    }
} finally {
    fclose($handle);
}

if ($map === []) {
    throw new RuntimeException('No default full case folding mappings found.');
}

$scalars = 0;
for ($point = 0; $point <= 0x10FFFF; ++$point) {
    if ($point >= 0xD800 && $point <= 0xDFFF) {
        continue;
    }

    $source = utf8($point);
    $expected = $map[$point] ?? $source;
    if (str_casefold($source) !== $expected) {
        throw new RuntimeException(sprintf('Case folding mismatch at U+%04X.', $point));
    }

    ++$scalars;
}

$comparisons = 0;
foreach ($map as $point => $expected) {
    $source = utf8($point);
    if (str_casefold($expected) !== $expected
        || !str_equals($source, $expected, ComparisonMode::UnicodeCaseless)
        || !str_equals($expected, $source, ComparisonMode::UnicodeCaseless)) {
        throw new RuntimeException(sprintf('Caseless matching or folding idempotence failed at U+%04X.', $point));
    }
    $comparisons += 3;
}

printf("Unicode 17.0.0 case folding: %d scalar values, %d nonidentity mappings, %d additional checks passed.\n",
    $scalars, count($map), $comparisons);
