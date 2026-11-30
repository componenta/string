<?php

declare(strict_types=1);

use Componenta\String\ComparisonMode;
use function Componenta\String\str_casefold;
use function Componenta\String\str_equals;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc !== 2 && $argc !== 3) {
    fwrite(STDERR, "Usage: php tools/check-casefold.php CaseFolding.txt [NormalizationTest.txt]\n");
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


// Optional cross-check of D145 (canonical caseless matching) against the
// runtime ICU's official normalization vectors and PHP 8.5's official
// case-fold mapping. Do not reuse the implementation's mb_convert_case
// pipeline to construct the expectation.
if ($argc === 3) {
    $replacements = [];
    foreach ($map as $point => $folded) {
        $replacements[utf8($point)] = $folded;
    }

    $decode = static function (string $field): string {
        $result = '';
        foreach (explode(' ', trim($field)) as $hex) {
            $result .= utf8(scalar($hex));
        }

        return $result;
    };

    $foldNfd = static function (string $nfd) use ($replacements): string {
        // Each replacement key is a single complete UTF-8 scalar.
        // strtr substitutes simultaneously, not recursively.
        $result = Normalizer::normalize(strtr($nfd, $replacements), Normalizer::FORM_D);
        if (!is_string($result)) {
            throw new RuntimeException('Unable to normalize the independent case-fold oracle.');
        }

        return $result;
    };

    $version = implode('.', array_slice(IntlChar::getUnicodeVersion(), 0, 3));
    $handle = fopen($argv[2], 'rb');
    if ($handle === false) {
        throw new RuntimeException('Unable to open normalization fixture.');
    }

    $vectors = 0;
    $canonicalChecks = 0;
    try {
        $header = fgets($handle);
        if ($header === false || !str_contains($header, 'NormalizationTest-' . $version . '.txt')) {
            throw new RuntimeException('Normalization fixture must match the runtime ICU Unicode version.');
        }

        $lineNumber = 1;
        while (($line = fgets($handle)) !== false) {
            ++$lineNumber;
            $line = trim(explode('#', $line, 2)[0]);
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }

            $fields = explode(';', $line);
            if (count($fields) < 5) {
                throw new RuntimeException('Malformed normalization vector on line ' . $lineNumber);
            }

            $values = array_map($decode, array_slice($fields, 0, 5));
            // UAX #15 guarantees the NFD of columns 1..3 is column 3,
            // and of columns 4..5 is column 5. Use these fixture values
            // rather than normalizing the source with the implementation.
            $firstClass = $foldNfd($values[2]);
            $secondClass = $foldNfd($values[4]);
            $expected = [$firstClass, $firstClass, $firstClass, $secondClass, $secondClass];

            foreach ($values as $leftIndex => $left) {
                foreach ($values as $rightIndex => $right) {
                    $matches = $expected[$leftIndex] === $expected[$rightIndex];
                    if (str_equals($left, $right, ComparisonMode::CanonicalCaseless) !== $matches) {
                        throw new RuntimeException(sprintf(
                            'Canonical caseless mismatch on line %d, inputs %d/%d.',
                            $lineNumber, $leftIndex, $rightIndex,
                        ));
                    }
                    ++$canonicalChecks;
                }
            }

            ++$vectors;
        }

        if (!feof($handle) || $vectors === 0) {
            throw new RuntimeException('Incomplete or empty normalization fixture.');
        }
    } finally {
        fclose($handle);
    }

    // Also cover each individual nonidentity full fold, including
    // characters with canonical decomposition and fold expansions.
    foreach ($map as $point => $folded) {
        $source = utf8($point);
        $sourceNfd = Normalizer::normalize($source, Normalizer::FORM_D);
        $foldedNfd = Normalizer::normalize($folded, Normalizer::FORM_D);
        if (!is_string($sourceNfd) || !is_string($foldedNfd)) {
            throw new RuntimeException('Unable to prepare scalar comparison oracle.');
        }

        $expected = $foldNfd($sourceNfd) === $foldNfd($foldedNfd);
        if (str_equals($source, $folded, ComparisonMode::CanonicalCaseless) !== $expected
            || str_equals($folded, $source, ComparisonMode::CanonicalCaseless) !== $expected) {
            throw new RuntimeException(sprintf('Canonical caseless mismatch for U+%04X.', $point));
        }
        $canonicalChecks += 2;
    }

    printf("Canonical caseless comparison (ICU Unicode %s, fold Unicode 17.0.0): %d normalization vectors, %d checks passed.\n",
        $version, $vectors, $canonicalChecks);
}
