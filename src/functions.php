<?php

declare(strict_types=1);

namespace Componenta\String;

use Componenta\String\Internal\Encoding;
use Componenta\String\Internal\LiteralSearch;
use Componenta\String\Internal\Unicode;
use Componenta\String\Internal\Units;
use Componenta\String\Internal\WordBoundaries;
use InvalidArgumentException;
use IntlChar;
use RuntimeException;

use function implode;
use function in_array;
use function str_replace;
use function substr;
use function trim;

/** Tests UTF-8 without changing input or global encoding settings. */
function str_is_utf8(string $value): bool
{
    return mb_check_encoding($value, 'UTF-8');
}

/** Counts bytes, Unicode code points, or extended grapheme clusters. */
function str_length(string $value, LengthUnit $unit = LengthUnit::Grapheme): int
{
    if ($unit !== LengthUnit::Byte) {
        Unicode::requireValid($value);
    }

    return Units::length($value, $unit);
}

/** Extracts a nonnegative range; out-of-range offsets return an empty string. */
function str_slice(string $value, int $offset, ?int $length = null, LengthUnit $unit = LengthUnit::Grapheme): string
{
    if ($offset < 0 || ($length !== null && $length < 0)) {
        throw new InvalidArgumentException('Offset and length must be nonnegative.');
    }

    if ($unit !== LengthUnit::Byte) {
        Unicode::requireValid($value);
    }

    return Units::slice($value, $offset, $length, $unit);
}

/** @return list<string> Empty input produces an empty list. */
function str_chunks(string $value, int $size = 1, LengthUnit $unit = LengthUnit::Grapheme): array
{
    if ($size < 1) {
        throw new InvalidArgumentException('Chunk size must be positive.');
    }

    if ($unit !== LengthUnit::Byte) {
        Unicode::requireValid($value);
    }

    return Units::split($value, $size, $unit);
}

/** Exact match; a grapheme match must start and end on grapheme boundaries. */
function str_position(string $value, string $needle, int $offset = 0, LengthUnit $unit = LengthUnit::Grapheme): ?int
{
    if ($offset < 0) {
        throw new InvalidArgumentException('Offset must be nonnegative.');
    }

    if ($unit !== LengthUnit::Byte) {
        Unicode::requireValid($value);
        Unicode::requireValid($needle);
    }

    return Units::position($value, $needle, $offset, $unit);
}

function str_normalize(string $value, NormalizationForm $form = NormalizationForm::NFC): string
{
    Unicode::requireValid($value);

    return Unicode::normalize($value, $form);
}

/** Full Unicode case folding, without normalization. */
function str_casefold(string $value): string
{
    Unicode::requireValid($value);

    return Unicode::fold($value);
}

/** Exact and ASCII-caseless modes accept arbitrary bytes. Other modes require UTF-8. */
function str_equals(string $left, string $right, ComparisonMode $mode = ComparisonMode::Exact): bool
{
    if ($mode === ComparisonMode::Exact) {
        return $left === $right;
    }

    if ($mode === ComparisonMode::AsciiCaseless) {
        return strcasecmp($left, $right) === 0;
    }

    Unicode::requireValid($left);
    Unicode::requireValid($right);

    return match ($mode) {
        ComparisonMode::UnicodeCaseless => Unicode::fold($left) === Unicode::fold($right),
        ComparisonMode::Canonical => Unicode::normalize($left, NormalizationForm::NFD) === Unicode::normalize($right, NormalizationForm::NFD),
        ComparisonMode::CanonicalCaseless => Unicode::canonicalFold($left) === Unicode::canonicalFold($right),
    };
}

/** Byte-exact extraction before the first or last nonempty delimiter; null if absent. */
function str_before(string $value, string $delimiter, bool $last = false): ?string
{
    if ($delimiter === '') {
        throw new InvalidArgumentException('Delimiter must not be empty.');
    }

    $position = $last ? LiteralSearch::last($value, $delimiter) : LiteralSearch::first($value, $delimiter);

    return $position === false ? null : substr($value, 0, $position);
}

/** Byte-exact extraction after the first or last nonempty delimiter; null if absent. */
function str_after(string $value, string $delimiter, bool $last = false): ?string
{
    if ($delimiter === '') {
        throw new InvalidArgumentException('Delimiter must not be empty.');
    }

    $position = $last ? LiteralSearch::last($value, $delimiter) : LiteralSearch::first($value, $delimiter);

    return $position === false ? null : substr($value, $position + strlen($delimiter));
}

/** Between the first opening delimiter and the first subsequent closing delimiter. */
function str_between(string $value, string $opening, string $closing): ?string
{
    if ($opening === '' || $closing === '') {
        throw new InvalidArgumentException('Delimiters must not be empty.');
    }

    $start = LiteralSearch::first($value, $opening);
    if ($start === false) {
        return null;
    }

    $start += strlen($opening);
    $end = LiteralSearch::first($value, $closing, $start);

    return $end === false ? null : substr($value, $start, $end - $start);
}

/** Replaces Unicode White_Space runs with one ASCII space; optionally trims edges. */
function str_collapse_whitespace(string $value, bool $trim = true): string
{
    Unicode::requireValid($value);

    $result = Unicode::replace('/[\p{Z}\x{0009}-\x{000D}\x{0085}]+/u', ' ', $value);

    return $trim ? trim($result, ' ') : $result;
}

/** Converts CRLF, CR, VT, FF, NEL, LS and PS to LF without changing other bytes. */
function str_normalize_line_endings(string $value): string
{
    Unicode::requireValid($value);

    return str_replace(["\r\n", "\r", "\v", "\f", "\u{0085}", "\u{2028}", "\u{2029}"], "\n", $value);
}

/** @return list<string> Preserves empty lines, including a final empty line. */
function str_lines(string $value): array
{
    return explode("\n", str_normalize_line_endings($value));
}

/** The limit includes the suffix; byte mode can split UTF-8. */
function str_truncate(string $value, int $limit, string $suffix = '…', LengthUnit $unit = LengthUnit::Grapheme): string
{
    if ($limit < 0) {
        throw new InvalidArgumentException('Limit must be nonnegative.');
    }

    if ($unit !== LengthUnit::Byte) {
        Unicode::requireValid($value);
        Unicode::requireValid($suffix);
    }

    if ($limit === 0) {
        return '';
    }

    // Every unit occupies at least one byte. Skip Unicode segmentation
    // when the byte length already proves the input fits the budget.
    if (strlen($value) <= $limit || Units::length($value, $unit) <= $limit) {
        return $value;
    }

    $suffixLength = Units::length($suffix, $unit);
    if ($suffixLength >= $limit) {
        return Units::slice($suffix, 0, $limit, $unit);
    }

    return Units::slice($value, 0, $limit - $suffixLength, $unit) . $suffix;
}

/**
 * Replaces hidden graphemes with one mask character each.
 * If requested visible ranges would expose all input, masks everything instead.
 * Display-only masking; not anonymization.
 */
function str_mask(string $value, int $visiblePrefix = 0, int $visibleSuffix = 0, string $mask = '*'): string
{
    if ($visiblePrefix < 0 || $visibleSuffix < 0) {
        throw new InvalidArgumentException('Visible counts must be nonnegative.');
    }

    Unicode::requireValid($value);
    Unicode::requireValid($mask);

    // IntlChar accepts exactly one Unicode code point. Use Unicode general
    // categories directly, independent of PCRE configuration.
    if (mb_strlen($mask, 'UTF-8') !== 1) {
        throw new InvalidArgumentException('Mask must be one letter, number, punctuation mark or symbol.');
    }

    $category = IntlChar::charType($mask);
    if (!in_array($category, [
        IntlChar::CHAR_CATEGORY_UPPERCASE_LETTER,
        IntlChar::CHAR_CATEGORY_LOWERCASE_LETTER,
        IntlChar::CHAR_CATEGORY_TITLECASE_LETTER,
        IntlChar::CHAR_CATEGORY_MODIFIER_LETTER,
        IntlChar::CHAR_CATEGORY_OTHER_LETTER,
        IntlChar::CHAR_CATEGORY_DECIMAL_DIGIT_NUMBER,
        IntlChar::CHAR_CATEGORY_LETTER_NUMBER,
        IntlChar::CHAR_CATEGORY_OTHER_NUMBER,
        IntlChar::CHAR_CATEGORY_DASH_PUNCTUATION,
        IntlChar::CHAR_CATEGORY_START_PUNCTUATION,
        IntlChar::CHAR_CATEGORY_END_PUNCTUATION,
        IntlChar::CHAR_CATEGORY_CONNECTOR_PUNCTUATION,
        IntlChar::CHAR_CATEGORY_OTHER_PUNCTUATION,
        IntlChar::CHAR_CATEGORY_INITIAL_PUNCTUATION,
        IntlChar::CHAR_CATEGORY_FINAL_PUNCTUATION,
        IntlChar::CHAR_CATEGORY_MATH_SYMBOL,
        IntlChar::CHAR_CATEGORY_CURRENCY_SYMBOL,
        IntlChar::CHAR_CATEGORY_MODIFIER_SYMBOL,
        IntlChar::CHAR_CATEGORY_OTHER_SYMBOL,
    ], true)) {
        throw new InvalidArgumentException('Mask must be one letter, number, punctuation mark or symbol.');
    }

    $length = Units::length($value, LengthUnit::Grapheme);
    if ($visiblePrefix >= $length || $visibleSuffix >= $length - $visiblePrefix) {
        return str_repeat($mask, $length);
    }

    return Units::slice($value, 0, $visiblePrefix, LengthUnit::Grapheme)
        . str_repeat($mask, $length - $visiblePrefix - $visibleSuffix)
        . Units::slice($value, $length - $visibleSuffix, $visibleSuffix, LengthUnit::Grapheme);
}

/** @return list<string> ICU lexical words; punctuation and whitespace are omitted. */
function str_words(string $value, string $locale = 'root'): array
{
    Unicode::requireValid($value);
    $words = [];

    foreach (WordBoundaries::iterate($value, $locale) as [$start, $end]) {
        $words[] = substr($value, $start, $end - $start);
    }

    return $words;
}

/** Preserves original bytes up to the last retained lexical word, then appends suffix. */
function str_truncate_words(string $value, int $limit, string $suffix = '…', string $locale = 'root'): string
{
    if ($limit < 0) {
        throw new InvalidArgumentException('Limit must be nonnegative.');
    }

    Unicode::requireValid($value);
    Unicode::requireValid($suffix);

    $count = 0;
    $lastEnd = 0;

    foreach (WordBoundaries::iterate($value, $locale) as [, $end]) {
        if ($count === $limit) {
            return substr($value, 0, $lastEnd) . $suffix;
        }

        ++$count;
        $lastEnd = $end;
    }

    return $value;
}

/**
 * Splits names at non-letter/number/mark runs and case transitions.
 * Digits stay with the preceding word; a digit-to-uppercase transition splits.
 *
 * @return list<string>
 */
function str_name_words(string $value): array
{
    Unicode::requireValid($value);
    $value = Unicode::normalize($value, NormalizationForm::NFC);

    $value = Unicode::replace('/([\p{Ll}\p{N}]\p{M}*+)(?=[\p{Lu}\p{Lt}])/u', '$1 ', $value);
    $value = Unicode::replace('/([\p{Lu}\p{Lt}]\p{M}*+)(?=[\p{Lu}\p{Lt}]\p{M}*+\p{Ll})/u', '$1 ', $value);

    $parts = preg_split('/[^\p{L}\p{N}\p{M}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);

    if ($parts === false) {
        throw new RuntimeException('Unable to split name: ' . preg_last_error_msg());
    }

    return $parts;
}

function str_snake(string $value): string
{
    return implode('_', array_map(static fn(string $word): string => mb_strtolower($word, 'UTF-8'), str_name_words($value)));
}

function str_kebab(string $value): string
{
    return implode('-', array_map(static fn(string $word): string => mb_strtolower($word, 'UTF-8'), str_name_words($value)));
}

function str_pascal(string $value): string
{
    return implode('', array_map(
        static fn(string $word): string => mb_ucfirst(mb_strtolower($word, 'UTF-8'), 'UTF-8'),
        str_name_words($value),
    ));
}

function str_camel(string $value): string
{
    $words = str_name_words($value);
    $result = '';

    foreach ($words as $index => $word) {
        $word = mb_strtolower($word, 'UTF-8');
        $result .= $index === 0 ? $word : mb_ucfirst($word, 'UTF-8');
    }

    return $result;
}

/**
 * Lossless Unicode character conversion via iconv, without //IGNORE or //TRANSLIT.
 * Generic UTF-16/32 consumes an optional BOM and defaults to big-endian.
 * Generic UTF-16/32 output has a big-endian BOM; explicit endianness does not.
 */
function str_convert_encoding(string $value, string $from, string $to): string
{
    return Encoding::convert($value, $from, $to);
}
