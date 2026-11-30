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
use function Componenta\String\str_mask;
use function Componenta\String\str_truncate;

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
    $points = [];
    $current = '';
    foreach ($tokens as $token) {
        if ($token === '÷') {
            if ($current !== '') {
                $clusters[] = $current;
                $current = '';
            }
        } elseif ($token !== '×') {
            $point = textFromHex($token);
            $points[] = $point;
            $current .= $point;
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
    // Derive ranges and search expectations from the official boundary
    // markers, not from the implementation's own segmentation.
    $count = count($clusters);
    $boundaries = [0];
    foreach ($clusters as $cluster) {
        $boundaries[] = end($boundaries) + strlen($cluster);
    }

    for ($size = 1; $size <= $count + 1; ++$size) {
        $expected = array_map(static fn(array $chunk): string => implode('', $chunk), array_chunk($clusters, $size));
        if (str_chunks($value, $size) !== $expected) {
            throw new RuntimeException(sprintf('Chunk mismatch on line %d, size %d', $line, $size));
        }
        ++$checks;
    }

    for ($offset = 0; $offset <= $count + 1; ++$offset) {
        $expected = implode('', array_slice($clusters, $offset));
        if (str_slice($value, $offset) !== $expected) {
            throw new RuntimeException(sprintf('Remainder mismatch on line %d, offset %d', $line, $offset));
        }
        ++$checks;

        for ($size = 0; $size <= $count + 1; ++$size) {
            $expected = implode('', array_slice($clusters, $offset, $size));
            if (str_slice($value, $offset, $size) !== $expected) {
                throw new RuntimeException(sprintf('Slice mismatch on line %d, offset %d, size %d', $line, $offset, $size));
            }
            ++$checks;

            $expected = $offset + $size >= $count
                ? str_repeat('*', $count)
                : implode('', array_slice($clusters, 0, $offset))
                    . str_repeat('*', $count - $offset - $size)
                    . ($size === 0 ? '' : implode('', array_slice($clusters, -$size)));
            if (str_mask($value, $offset, $size) !== $expected) {
                throw new RuntimeException(sprintf('Mask mismatch on line %d, prefix %d, suffix %d', $line, $offset, $size));
            }
            ++$checks;
        }
    }

    for ($limit = 0; $limit <= $count + 1; ++$limit) {
        $expected = $limit >= $count ? $value : ($limit === 0 ? '' : implode('', array_slice($clusters, 0, $limit - 1)) . '…');
        if (str_truncate($value, $limit) !== $expected) {
            throw new RuntimeException(sprintf('Truncation mismatch on line %d, limit %d', $line, $limit));
        }
        ++$checks;
    }

    // Include every contiguous code-point range, including ranges inside a
    // grapheme, as well as an empty needle and an ordinarily absent string.
    $needles = ['', "\u{10FFFF}\u{10FFFF}\u{10FFFF}"];
    for ($start = 0; $start < count($points); ++$start) {
        for ($end = $start + 1; $end <= count($points); ++$end) {
            $needles[] = implode('', array_slice($points, $start, $end - $start));
        }
    }

    foreach (array_unique($needles) as $needle) {
        for ($offset = 0; $offset <= $count + 1; ++$offset) {
            $expected = null;
            for ($index = $offset; $index <= $count; ++$index) {
                $start = $boundaries[$index];
                if (in_array($start + strlen($needle), $boundaries, true)
                    && substr($value, $start, strlen($needle)) === $needle) {
                    $expected = $index;
                    break;
                }
            }

            if (str_position($value, $needle, $offset) !== $expected) {
                throw new RuntimeException(sprintf('Search mismatch on line %d, needle %s, offset %d', $line, bin2hex($needle), $offset));
            }
            ++$checks;
        }
    }

    ++$graphemeVectors;
}

if ($normalizationVectors === 0 || $graphemeVectors === 0) {
    throw new RuntimeException('Unicode fixtures must contain test vectors.');
}

printf("Unicode %s: %d normalization vectors, %d grapheme vectors, %d checks passed.\n",
    $version, $normalizationVectors, $graphemeVectors, $checks);
