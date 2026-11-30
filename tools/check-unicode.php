<?php

declare(strict_types=1);

use Componenta\String\NormalizationForm;
use Componenta\String\ComparisonMode;
use function Componenta\String\str_equals;
use function Componenta\String\str_chunks;
use function Componenta\String\str_length;
use function Componenta\String\str_normalize;
use function Componenta\String\str_position;
use function Componenta\String\str_slice;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php tools/check-unicode.php NormalizationTest.txt GraphemeBreakTest.txt\n");
    exit(2);
}

$version = implode('.', array_slice(IntlChar::getUnicodeVersion(), 0, 3));

function textFromHex(string $sequence): string
{
    $result = '';
    foreach (explode(' ', trim($sequence)) as $hex) {
        if (preg_match('/\A[0-9A-Fa-f]+\z/D', $hex) !== 1) {
            throw new RuntimeException('Invalid Unicode code point in fixture.');
        }

        $character = mb_chr((int) hexdec($hex), 'UTF-8');
        if ($character === false) {
            throw new RuntimeException('Unable to decode fixture code point.');
        }
        $result .= $character;
    }

    return $result;
}

/** @return Generator<int, string> */
function vectors(string $path, string $expectedHeader): Generator
{
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Unable to open ' . $path);
    }

    try {
        $header = fgets($handle);
        if ($header === false || !str_contains($header, $expectedHeader)) {
            throw new RuntimeException('Fixture must match ICU Unicode version: ' . $expectedHeader);
        }

        $line = 1;
        while (($text = fgets($handle)) !== false) {
            ++$line;
            $text = trim(explode('#', $text, 2)[0]);
            if ($text !== '' && !str_starts_with($text, '@')) {
                yield $line => $text;
            }
        }

        if (!feof($handle)) {
            throw new RuntimeException('Unable to read complete fixture: ' . $path);
        }
    } finally {
        fclose($handle);
    }
}

$checks = 0;
$normalizationVectors = 0;
foreach (vectors($argv[1], 'NormalizationTest-' . $version . '.txt') as $line => $vector) {
    $fields = explode(';', $vector);
    if (count($fields) < 5) {
        throw new RuntimeException('Malformed normalization vector on line ' . $line);
    }

    $values = array_map(textFromHex(...), array_slice($fields, 0, 5));
    foreach ($values as $index => $value) {
        foreach ([
            [NormalizationForm::NFC, $index < 3 ? 1 : 3],
            [NormalizationForm::NFD, $index < 3 ? 2 : 4],
            [NormalizationForm::NFKC, 3],
            [NormalizationForm::NFKD, 4],
        ] as [$form, $expected]) {
            if (str_normalize($value, $form) !== $values[$expected]) {
                throw new RuntimeException(sprintf('Normalization mismatch on line %d, %s, input %d', $line, $form->name, $index));
            }
            ++$checks;
        }
    }
    // The test data specifies canonical equivalence classes through NFD.
    foreach ($values as $leftIndex => $left) {
        foreach ($values as $rightIndex => $right) {
            $expected = $values[$leftIndex < 3 ? 2 : 4] === $values[$rightIndex < 3 ? 2 : 4];
            if (str_equals($left, $right, ComparisonMode::Canonical) !== $expected) {
                throw new RuntimeException(sprintf('Canonical comparison mismatch on line %d, inputs %d/%d', $line, $leftIndex, $rightIndex));
            }
            ++$checks;
        }
    }

    ++$normalizationVectors;
}

$graphemeVectors = 0;
foreach (vectors($argv[2], 'GraphemeBreakTest-' . $version . '.txt') as $line => $vector) {
    $tokens = preg_split('/\s+/', $vector);
    if ($tokens === false || count($tokens) < 3 || $tokens[0] !== '÷' || end($tokens) !== '÷') {
        throw new RuntimeException('Malformed grapheme vector on line ' . $line);
    }

    $clusters = [];
    $current = '';
    foreach ($tokens as $token) {
        if ($token === '÷') {
            if ($current !== '') {
                $clusters[] = $current;
                $current = '';
            }
        } elseif ($token !== '×') {
            $current .= textFromHex($token);
        }
    }

    $value = implode('', $clusters);
    if (str_chunks($value) !== $clusters || str_length($value) !== count($clusters)) {
        throw new RuntimeException('Grapheme segmentation mismatch on line ' . $line);
    }
    $checks += 2;

    foreach ($clusters as $index => $cluster) {
        if (str_slice($value, $index, 1) !== $cluster || str_position($value, $cluster, $index) !== $index) {
            throw new RuntimeException(sprintf('Grapheme offset mismatch on line %d, cluster %d', $line, $index));
        }
        $checks += 2;
    }
    ++$graphemeVectors;
}

if ($normalizationVectors === 0 || $graphemeVectors === 0) {
    throw new RuntimeException('Unicode fixtures must contain test vectors.');
}

printf("Unicode %s: %d normalization vectors, %d grapheme vectors, %d checks passed.\n",
    $version, $normalizationVectors, $graphemeVectors, $checks);
