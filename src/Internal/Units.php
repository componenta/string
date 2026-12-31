<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Componenta\String\LengthUnit;
use IntlBreakIterator;
use RuntimeException;

use function min;
use function str_contains;
use function strpos;
use function substr;

/** @internal Operations on previously validated strings, except in byte mode. */
final class Units
{
    private function __construct() {}

    public static function length(string $value, LengthUnit $unit): int
    {
        return match ($unit) {
            LengthUnit::Byte => strlen($value),
            LengthUnit::CodePoint => mb_strlen($value, 'UTF-8'),
            LengthUnit::Grapheme => self::graphemeLength($value),
        };
    }

    private static function graphemeLength(string $value): int
    {
        $length = grapheme_strlen($value);

        if (!is_int($length)) {
            throw new RuntimeException('Unable to measure grapheme length.');
        }

        return $length;
    }

    /** Offset and length are nonnegative. Offsets beyond the end are clamped. */
    public static function slice(string $value, int $offset, ?int $length, LengthUnit $unit): string
    {
        // Every unit occupies at least one byte. Clamp huge integer arguments
        // before passing them to native extensions with smaller offset limits.
        $bytes = strlen($value);
        if ($length === 0 || $offset >= $bytes) {
            return '';
        }

        $length = min($length ?? $bytes, $bytes);

        if ($offset === 0 && $length === $bytes) {
            return $value;
        }

        return match ($unit) {
            LengthUnit::Byte => substr($value, $offset, $length),
            LengthUnit::CodePoint => mb_substr($value, $offset, $length, 'UTF-8'),
            LengthUnit::Grapheme => self::graphemeSlice($value, $offset, $length),
        };
    }

    private static function graphemeSlice(string $value, int $offset, ?int $length): string
    {
        $result = grapheme_substr($value, $offset, $length, 'root');

        if ($result === false) {
            throw new RuntimeException('Unable to extract grapheme slice.');
        }

        return $result;
    }

    /**
     * @param positive-int $size
     * @return list<string>
     */
    public static function split(string $value, int $size, LengthUnit $unit): array
    {
        if ($value === '') {
            return [];
        }

        // A byte-length upper bound also covers every Unicode unit count.
        // Return the original string instead of copying it through intl.
        if ($size >= strlen($value)) {
            return [$value];
        }

        return match ($unit) {
            LengthUnit::Byte => str_split($value, $size),
            LengthUnit::CodePoint => mb_str_split($value, $size, 'UTF-8'),
            LengthUnit::Grapheme => self::graphemeSplit($value, $size),
        };
    }

    /** @return list<string> */
    private static function graphemeSplit(string $value, int $size): array
    {
        $result = grapheme_str_split($value, $size);

        if ($result === false) {
            throw new RuntimeException('Unable to split graphemes.');
        }

        // ext-intl guarantees an array of strings on success.
        /** @var list<string> $chunks */
        $chunks = array_values($result);

        return $chunks;
    }

    public static function position(string $value, string $needle, int $offset, LengthUnit $unit): ?int
    {
        if ($offset > strlen($value)) {
            return null;
        }

        if ($unit === LengthUnit::Byte) {
            $position = LiteralSearch::first($value, $needle, $offset);

            return $position === false ? null : $position;
        }

        if ($needle === '') {
            return $offset <= self::length($value, $unit) ? $offset : null;
        }

        if ($unit === LengthUnit::CodePoint) {
            if ($offset !== 0 && $offset >= mb_strlen($value, 'UTF-8')) {
                return null;
            }

            // Keep the native code-point path for short needles. Long
            // needles use bounded literal search; valid UTF-8 guarantees that
            // a complete UTF-8 needle cannot start inside a code point.
            if (strlen($needle) <= LiteralSearch::ANCHOR_SIZE) {
                $position = mb_strpos($value, $needle, $offset, 'UTF-8');

                return $position === false ? null : $position;
            }

            $byteOffset = $offset === 0 ? 0 : strlen(mb_substr($value, 0, $offset, 'UTF-8'));
            $position = LiteralSearch::first($value, $needle, $byteOffset);

            return $position === false ? null : mb_strlen(substr($value, 0, $position), 'UTF-8');
        }

        // Every ASCII code point forms a grapheme except the CRLF pair.
        if (mb_check_encoding($value, 'ASCII') && !str_contains($value, "\r\n")) {
            $position = LiteralSearch::first($value, $needle, $offset);

            return $position === false ? null : $position;
        }

        // Offset is measured in graphemes, not bytes. A prefix ending at a
        // grapheme boundary also gives the first eligible byte offset.
        $start = $offset === 0 ? 0 : strlen(self::graphemeSlice($value, 0, $offset));
        $candidate = LiteralSearch::first($value, $needle, $start);
        if ($candidate === false) {
            return null;
        }

        // ICU collation search can equate distinct byte sequences. Check the
        // first exact match using ICU boundaries without normalizing the input.
        $iterator = Unicode::characters($value);
        $needleBytes = strlen($needle);
        if ($iterator->isBoundary($candidate) && $iterator->isBoundary($candidate + $needleBytes)) {
            return self::graphemeLength(substr($value, 0, $candidate));
        }

        // Random isBoundary calls can rescan a long run of regional indicators.
        // On repeated partial matches, traverse start and end boundaries in
        // forward order. No array of all graphemes is materialized.
        return self::nextGraphemeMatch($value, $needle, $candidate + 1);
    }

    private static function nextGraphemeMatch(string $value, string $needle, int $offset): ?int
    {
        $starts = Unicode::characters($value);
        $ends = Unicode::characters($value);
        $end = $ends->first();
        $needleBytes = strlen($needle);
        // The native path stays allocation-free for short needles. Long
        // repeated partial matches share one KMP prefix table and scan.
        $find = $needleBytes <= LiteralSearch::ANCHOR_SIZE
            ? static fn(int $from): int|false => strpos($value, $needle, $from)
            : (new LiteralMatchCursor($value, $needle, $offset))->findAtOrAfter(...);

        $candidate = $find($offset);

        // Iterating the start boundaries guarantees forward progress even
        // when there are many overlapping partial byte matches.
        for ($index = 0, $start = $starts->first(); $start !== IntlBreakIterator::DONE; ++$index, $start = $starts->next()) {
            if ($candidate === false) {
                return null;
            }

            if ($start < $candidate) {
                continue;
            }

            if ($start > $candidate) {
                // All positions before the next start boundary are ineligible.
                $candidate = $find($start);
                if ($candidate !== $start) {
                    continue;
                }
            }

            $target = $candidate + $needleBytes;
            while ($end !== IntlBreakIterator::DONE && $end < $target) {
                $end = $ends->next();
            }

            if ($end === $target) {
                return $index;
            }

            if ($end === IntlBreakIterator::DONE) {
                throw new RuntimeException('Unexpected end of grapheme boundaries.');
            }

            // A later match ending before the next end boundary is ineligible.
            $candidate = $find($end - $needleBytes);
        }

        return null;
    }
}
