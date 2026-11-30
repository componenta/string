<?php

declare(strict_types=1);

use Componenta\String\ComparisonMode;
use Componenta\String\Tools\UnicodeFixture;
use function Componenta\String\str_casefold;
use function Componenta\String\str_equals;

require dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/UnicodeFixture.php';

if ($argc !== 2 && $argc !== 3) {
    fwrite(STDERR, "Usage: php tools/check-casefold.php CaseFolding.txt [NormalizationTest.txt]\n");
    exit(2);
}

// PHP 8.5's mbstring tables implement Unicode 17.0, independently of ICU.
if (PHP_VERSION_ID < 80500 || PHP_VERSION_ID >= 80600) {
    throw new RuntimeException('This case-folding fixture version is pinned to PHP 8.5.');
}

/** @var array<int, string> $map */
$map = [];
foreach (UnicodeFixture::rows($argv[1], 'CaseFolding-17.0.0.txt') as $line => [$section, $data]) {
    $fields = array_map(trim(...), explode(';', $data));
    if ($section !== null || count($fields) !== 4 || $fields[3] !== ''
        || !in_array($fields[1], ['C', 'F', 'S', 'T'], true)) {
        throw new RuntimeException('Malformed case folding vector on line ' . $line);
    }

    $point = UnicodeFixture::scalar($fields[0]);
    $folded = UnicodeFixture::text($fields[2]);

    // Default full folding uses Common + Full, not Simple or Turkic.
    if ($fields[1] !== 'C' && $fields[1] !== 'F') {
        continue;
    }

    if (array_key_exists($point, $map)) {
        throw new RuntimeException('Duplicate full folding mapping.');
    }

    $map[$point] = $folded;
}

if (count($map) !== 1585) {
    throw new RuntimeException('Incomplete Unicode 17.0.0 full folding map.');
}

$scalars = 0;
for ($point = 0; $point <= 0x10FFFF; ++$point) {
    if ($point >= 0xD800 && $point <= 0xDFFF) {
        continue;
    }

    $source = UnicodeFixture::utf8($point);
    $expected = $map[$point] ?? $source;
    if (str_casefold($source) !== $expected) {
        throw new RuntimeException(sprintf('Case folding mismatch at U+%04X.', $point));
    }

    ++$scalars;
}

$comparisons = 0;
foreach ($map as $point => $expected) {
    $source = UnicodeFixture::utf8($point);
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
        $replacements[UnicodeFixture::utf8($point)] = $folded;
    }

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
    $vectors = 0;
    $canonicalChecks = 0;
    foreach (UnicodeFixture::normalizationRows($argv[2], $version) as $lineNumber => [, $values]) {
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

    // Also cover each individual nonidentity full fold, including
    // characters with canonical decomposition and fold expansions.
    foreach ($map as $point => $folded) {
        $source = UnicodeFixture::utf8($point);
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
