<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Componenta\String\LengthUnit;
use IntlBreakIterator;
use RuntimeException;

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
        if ($offset >= $bytes || $length === 0) {
            return '';
        }

        if ($length !== null) {
            $length = min($length, $bytes);
        }

        if ($offset === 0 && ($length === null || $length >= $bytes)) {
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

        $size = min($size, strlen($value));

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
            $position = strpos($value, $needle, $offset);

            return $position === false ? null : $position;
        }

        $length = self::length($value, $unit);
        if ($offset > $length) {
            return null;
        }

        if ($needle === '') {
            return $offset;
        }

        if ($offset === $length) {
            return null;
        }

        if ($unit === LengthUnit::CodePoint) {
            // mb_strpos on valid UTF-8 is exact and returns code-point offsets.
            $position = mb_strpos($value, $needle, $offset, 'UTF-8');

            return $position === false ? null : $position;
        }

        // Do not use grapheme_strpos: ICU collation can equate distinct byte
        // sequences. Find literal bytes and require both grapheme boundaries.
        $start = strlen(self::slice($value, 0, $offset, LengthUnit::Grapheme));
        $candidate = strpos($value, $needle, $start);

        if ($candidate === false) {
            return null;
        }

        $iterator = Unicode::characters($value);
        $needleBytes = strlen($needle);
        do {
            if ($iterator->isBoundary($candidate) && $iterator->isBoundary($candidate + $needleBytes)) {
                return self::graphemeLength(substr($value, 0, $candidate));
            }

            // Advance one byte, not the needle length: overlapping matches
            // can start at different valid boundaries.
            $candidate = strpos($value, $needle, $candidate + 1);
        } while ($candidate !== false);

        return null;
    }
}
