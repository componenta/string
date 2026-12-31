<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Generator;
use RuntimeException;

use function min;

/** @internal Monotonic exact byte-match cursor for overlapping long-needle searches. */
final class LiteralMatchCursor
{
    /** @var Generator<int, int, mixed, void> */
    private readonly Generator $matches;

    public function __construct(string $value, string $needle, int $offset)
    {
        $this->matches = self::linearMatches($value, $needle, $offset);
    }

    /** Offsets must be nondecreasing and at least the initial offset. */
    public function findAtOrAfter(int $offset): int|false
    {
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
    private static function linearMatches(string $value, string $needle, int $offset): Generator
    {
        $length = strlen($needle);
        $bytes = strlen($value);
        if ($offset > $bytes - $length) {
            return;
        }

        // A compact uint32 prefix table avoids one PHP zval per needle byte.
        // ICU uses signed 32-bit boundary indexes; reject an unrepresentable
        // table before multiplying its length, including on 32-bit PHP.
        if ($length > min(0x7FFFFFFF, intdiv(PHP_INT_MAX, 4))) {
            throw new RuntimeException('Needle is too large for linear literal search.');
        }

        $table = str_repeat("\0", $length * 4);
        for ($index = 1, $matched = 0; $index < $length; ++$index) {
            $byte = $needle[$index];
            while ($matched > 0 && $needle[$matched] !== $byte) {
                $matched = self::prefixAt($table, $matched - 1);
            }

            if ($needle[$matched] === $byte) {
                ++$matched;
            }

            // Fixed-size, little-endian entries; no repeated table reallocations.
            $cell = $index * 4;
            $entry = pack('V', $matched);
            $table[$cell] = $entry[0];
            $table[$cell + 1] = $entry[1];
            $table[$cell + 2] = $entry[2];
            $table[$cell + 3] = $entry[3];
        }

        for ($index = $offset, $matched = 0; $index < $bytes; ++$index) {
            $byte = $value[$index];
            while ($matched > 0 && $needle[$matched] !== $byte) {
                $matched = self::prefixAt($table, $matched - 1);
            }

            if ($needle[$matched] === $byte) {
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
        // Every lookup addresses a previously initialized uint32 entry.
        /** @var array{1: int} $entry */
        $entry = unpack('V', $table, $index * 4);

        return $entry[1];
    }
}
