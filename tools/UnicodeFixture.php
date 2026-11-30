<?php

declare(strict_types=1);

namespace Componenta\String\Tools;

use Generator;
use RuntimeException;

/** Strict reader for the official Unicode test fixtures; development only. */
final class UnicodeFixture
{
    private function __construct() {}

    /**
     * @return Generator<int, array{?int, string}, mixed, void> Line number => [section, data].
     */
    public static function rows(string $path, string $expectedHeader, bool $requireCount = false): Generator
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open fixture: ' . $path);
        }

        try {
            $header = fgets($handle);
            if ($header === false || trim($header) !== '# ' . $expectedHeader) {
                throw new RuntimeException('Unexpected fixture header: ' . $expectedHeader);
            }

            $line = 1;
            $section = null;
            $count = 0;
            $declared = null;
            $end = false;
            while (($raw = fgets($handle)) !== false) {
                ++$line;
                $raw = trim($raw);
                if ($raw === '') {
                    continue;
                }

                if ($end) {
                    throw new RuntimeException('Unexpected content after fixture EOF on line ' . $line);
                }

                if ($raw === '# EOF') {
                    $end = true;
                    continue;
                }

                if (preg_match('/\A# Lines: ([0-9]+)\z/D', $raw, $matches) === 1) {
                    if ($declared !== null) {
                        throw new RuntimeException('Duplicate fixture line count.');
                    }

                    $declared = (int) $matches[1];
                    continue;
                }

                $data = trim(explode('#', $raw, 2)[0]);
                if ($data === '') {
                    continue;
                }

                if ($declared !== null) {
                    throw new RuntimeException('Unexpected data after fixture line count on line ' . $line);
                }

                if (str_starts_with($data, '@')) {
                    if (preg_match('/\A@Part([0-9]+)\z/D', $data, $matches) !== 1
                        || (int) $matches[1] !== ($section === null ? 0 : $section + 1)) {
                        throw new RuntimeException('Unexpected fixture section on line ' . $line);
                    }

                    $section = (int) $matches[1];
                    continue;
                }

                ++$count;
                yield $line => [$section, $data];
            }

            if (!feof($handle) || !$end || $count === 0) {
                throw new RuntimeException('Incomplete or empty fixture: ' . $path);
            }

            if (($requireCount && $declared === null) || ($declared !== null && $declared !== $count)) {
                throw new RuntimeException('Fixture line count mismatch: ' . $path);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return Generator<int, array{int, list<string>}, mixed, void>
     */
    public static function normalizationRows(string $path, string $version): Generator
    {
        $sections = [];
        foreach (self::rows($path, 'NormalizationTest-' . $version . '.txt') as $line => [$section, $data]) {
            if ($section === null) {
                throw new RuntimeException('Normalization vector outside a section on line ' . $line);
            }

            $fields = array_map(trim(...), explode(';', $data));
            if (count($fields) !== 6 || $fields[5] !== '') {
                throw new RuntimeException('Malformed normalization vector on line ' . $line);
            }

            $values = array_map(self::text(...), array_slice($fields, 0, 5));
            if ($section === 1 && mb_strlen($values[0], 'UTF-8') !== 1) {
                throw new RuntimeException('Expected a single scalar in normalization Part 1 on line ' . $line);
            }

            $sections[$section] = true;
            yield $line => [$section, $values];
        }

        // Parts 0..3 contain the core cases. Later Unicode versions may
        // supply additional sections; all of their rows are checked too.
        if (!isset($sections[0], $sections[1], $sections[2], $sections[3])) {
            throw new RuntimeException('Missing required normalization test section.');
        }
    }

    /** @return array{list<string>, list<string>} Clusters and individual scalars. */
    public static function graphemes(string $vector): array
    {
        $tokens = preg_split('/\s+/', $vector);
        if ($tokens === false || count($tokens) < 3 || count($tokens) % 2 !== 1
            || $tokens[0] !== '÷' || end($tokens) !== '÷') {
            throw new RuntimeException('Malformed grapheme vector.');
        }

        $clusters = [];
        $points = [];
        $current = '';
        foreach ($tokens as $index => $token) {
            if ($index % 2 === 0) {
                if ($token !== '÷' && $token !== '×') {
                    throw new RuntimeException('Expected grapheme boundary marker.');
                }

                if ($token === '÷' && $index !== 0) {
                    $clusters[] = $current;
                    $current = '';
                }
            } else {
                $point = self::utf8(self::scalar($token));
                $points[] = $point;
                $current .= $point;
            }
        }

        return [$clusters, $points];
    }

    public static function scalar(string $hex): int
    {
        if (preg_match('/\A[0-9A-Fa-f]{1,6}\z/D', $hex) !== 1) {
            throw new RuntimeException('Malformed scalar in Unicode fixture.');
        }

        $point = (int) hexdec($hex);
        if ($point > 0x10FFFF || ($point >= 0xD800 && $point <= 0xDFFF)) {
            throw new RuntimeException('Non-scalar value in Unicode fixture.');
        }

        return $point;
    }

    public static function utf8(int $point): string
    {
        $value = mb_chr($point, 'UTF-8');
        if ($value === false) {
            throw new RuntimeException('Unable to encode fixture scalar.');
        }

        return $value;
    }

    public static function text(string $sequence): string
    {
        $result = '';
        foreach (explode(' ', trim($sequence)) as $hex) {
            $result .= self::utf8(self::scalar($hex));
        }

        return $result;
    }
}
