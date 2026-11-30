<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Generator;
use RuntimeException;

/**
 * @internal Monotonic exact byte-match cursor used after a rejected grapheme match.
 *
 * The first lookup and short needles use native strpos. Repeated lookups
 * with a longer needle use a single overlapping KMP scan instead of repeatedly
 * preprocessing and comparing the same long prefix.
 */
final class LiteralMatchCursor
{
    private const int LINEAR_THRESHOLD = 64;

    private bool $searched = false;

    /** @var Generator<int, int, mixed, void>|null */
    private ?Generator $matches = null;

    public function __construct(private readonly string $value, private readonly string $needle) {}

    /** Offsets must be nondecreasing. Returns the first match at or after offset. */
    public function findAtOrAfter(int $offset): int|false
    {
        if (!$this->searched || strlen($this->needle) < self::LINEAR_THRESHOLD) {
            $this->searched = true;

            return strpos($this->value, $this->needle, $offset);
        }

        if ($offset > strlen($this->value) - strlen($this->needle)) {
            return false;
        }

        $this->matches ??= $this->linearMatches($offset);

        while ($this->matches->valid()) {
            $position = $this->matches->current();
            if ($position >= $offset) {
                return $position;
            }

            $this->matches->next();
        }

        return false;
    }

    /** @return Generator<int, int, mixed, void> */
    private function linearMatches(int $offset): Generator
    {
        $length = strlen($this->needle);

        // A compact uint32 prefix table avoids one PHP zval per needle byte.
        // ICU uses signed 32-bit boundary indexes; reject an unrepresentable
        // table before multiplying its length, including on 32-bit PHP.
        if ($length > 0x7FFFFFFF || $length > intdiv(PHP_INT_MAX, 4)) {
            throw new RuntimeException('Needle is too large for linear grapheme search.');
        }

        $table = str_repeat("\0", $length * 4);
        for ($index = 1, $matched = 0; $index < $length; ++$index) {
            $byte = $this->needle[$index];
            while ($matched > 0 && $this->needle[$matched] !== $byte) {
                $matched = self::prefixAt($table, $matched - 1);
            }

            if ($this->needle[$matched] === $byte) {
                ++$matched;
            }

            // Fixed-size, little-endian entries; no repeated table reallocations.
            $cell = $index * 4;
            $table[$cell] = chr($matched & 0xFF);
            $table[$cell + 1] = chr(($matched >> 8) & 0xFF);
            $table[$cell + 2] = chr(($matched >> 16) & 0xFF);
            $table[$cell + 3] = chr(($matched >> 24) & 0xFF);
        }

        $bytes = strlen($this->value);
        for ($index = $offset, $matched = 0; $index < $bytes; ++$index) {
            $byte = $this->value[$index];
            while ($matched > 0 && $this->needle[$matched] !== $byte) {
                $matched = self::prefixAt($table, $matched - 1);
            }

            if ($this->needle[$matched] === $byte) {
                ++$matched;
            }

            if ($matched === $length) {
                yield $index - $length + 1;

                // Preserve overlapping matches; the next eligible grapheme
                // can start inside a previously rejected byte match.
                $matched = self::prefixAt($table, $matched - 1);
            }
        }
    }

    private static function prefixAt(string $table, int $index): int
    {
        $offset = $index * 4;

        return ord($table[$offset])
            | (ord($table[$offset + 1]) << 8)
            | (ord($table[$offset + 2]) << 16)
            | (ord($table[$offset + 3]) << 24);
    }
}
