<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use function strpos;
use function substr;

/**
 * @internal Bounded native anchors for literal search, with a linear fallback.
 *
 * Native searching for a fixed-size prefix or suffix is bounded by the
 * input length. Verify at most one full candidate before switching to KMP.
 */
final class LiteralSearch
{
    public const int ANCHOR_SIZE = 64;

    private function __construct() {}

    /** A nonnegative byte offset within the input is required. */
    public static function first(string $value, string $needle, int $offset = 0): int|false
    {
        $length = strlen($needle);
        if ($length <= self::ANCHOR_SIZE) {
            return strpos($value, $needle, $offset);
        }

        $lastStart = strlen($value) - $length;
        if ($offset > $lastStart) {
            return false;
        }

        $candidate = strpos($value, substr($needle, 0, self::ANCHOR_SIZE), $offset);
        if ($candidate === false || $candidate > $lastStart) {
            return false;
        }

        if (substr_compare($value, $needle, $candidate, $length) === 0) {
            return $candidate;
        }

        // A later match must contain the complementary suffix at the
        // corresponding offset. Reject absent suffixes without allocating
        // a prefix table, and skip candidates before the first eligible one.
        $suffixOffset = $length - self::ANCHOR_SIZE;
        $suffixPosition = strpos($value, substr($needle, $suffixOffset), $candidate + 1 + $suffixOffset);
        if ($suffixPosition === false) {
            return false;
        }

        $next = $suffixPosition - $suffixOffset;

        return (new LiteralMatchCursor($value, $needle, $next))->findAtOrAfter($next);
    }

    /** Returns the last literal occurrence, including overlapping matches. */
    public static function last(string $value, string $needle): int|false
    {
        $length = strlen($needle);
        if ($length <= self::ANCHOR_SIZE) {
            return strrpos($value, $needle);
        }

        if ($length > strlen($value)) {
            return false;
        }

        $suffixOffset = $length - self::ANCHOR_SIZE;
        $suffixPosition = strrpos($value, substr($needle, $suffixOffset));
        if ($suffixPosition === false || $suffixPosition < $suffixOffset) {
            return false;
        }

        $candidate = $suffixPosition - $suffixOffset;
        if (substr_compare($value, $needle, $candidate, $length) === 0) {
            return $candidate;
        }

        // An earlier match must contain the complementary prefix before
        // the rejected suffix candidate. Otherwise no table is necessary.
        $prefixPosition = strpos($value, substr($needle, 0, self::ANCHOR_SIZE));
        if ($prefixPosition === false || $prefixPosition >= $candidate) {
            return false;
        }

        // A single forward scan keeps the latest matching offset without
        // reversing or copying the input.
        $cursor = new LiteralMatchCursor($value, $needle, $prefixPosition);
        $last = false;
        $offset = $prefixPosition;
        while (($position = $cursor->findAtOrAfter($offset)) !== false) {
            $last = $position;
            $offset = $position + 1;
        }

        return $last;
    }
}
