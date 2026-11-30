<?php

declare(strict_types=1);

namespace Componenta\String;

use Componenta\String\Internal\Unicode;
use Componenta\String\Internal\Units;
use Componenta\String\Internal\WordBoundaries;
use InvalidArgumentException;
use RuntimeException;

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

    $position = $last ? strrpos($value, $delimiter) : strpos($value, $delimiter);

    return $position === false ? null : substr($value, 0, $position);
}

/** Byte-exact extraction after the first or last nonempty delimiter; null if absent. */
function str_after(string $value, string $delimiter, bool $last = false): ?string
{
    if ($delimiter === '') {
        throw new InvalidArgumentException('Delimiter must not be empty.');
    }

    $position = $last ? strrpos($value, $delimiter) : strpos($value, $delimiter);

    return $position === false ? null : substr($value, $position + strlen($delimiter));
}

/** Between the first opening delimiter and the first subsequent closing delimiter. */
function str_between(string $value, string $opening, string $closing): ?string
{
    if ($opening === '' || $closing === '') {
        throw new InvalidArgumentException('Delimiters must not be empty.');
    }

    $start = strpos($value, $opening);
    if ($start === false) {
        return null;
    }

    $start += strlen($opening);
    $end = strpos($value, $closing, $start);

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

    if (Units::length($value, $unit) <= $limit) {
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

    // One non-mark, non-space, non-control code point, limiting expansion.
    $validMask = preg_match('/\A[\p{L}\p{N}\p{P}\p{S}]\z/u', $mask);
    if ($validMask === false) {
        throw new RuntimeException('Unable to validate mask: ' . preg_last_error_msg());
    }
    if ($validMask !== 1) {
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
 * Strict iconv conversion, without //IGNORE or //TRANSLIT modifiers.
 * Encodings must be recognized by mbstring and iconv. Mappings depend on the platform's iconv.
 */
function str_convert_encoding(string $value, string $from, string $to): string
{
    $alphanumeric = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $nameCharacters = $alphanumeric . '._:-';

    foreach ([$from, $to] as $encoding) {
        if (strspn($encoding, $alphanumeric) === 0 || strspn($encoding, $nameCharacters) !== strlen($encoding)) {
            throw new InvalidArgumentException('Encoding names must be explicit, without conversion modifiers.');
        }
    }

    // iconv implementations may accept out-of-range Unicode scalars (including
    // obsolete five-byte UTF-8 sequences). Require both libraries to recognize
    // the encoding and validate the input before calling iconv.
    try {
        $validInput = mb_check_encoding($value, $from);
        if (!mb_check_encoding('', $to)) {
            throw new InvalidArgumentException('Unsupported target encoding.');
        }
    } catch (\ValueError $exception) {
        throw new InvalidArgumentException('Unsupported encoding.', previous: $exception);
    }

    if (!$validInput) {
        throw new InvalidArgumentException('Input is not valid in the source encoding.');
    }

    // iconv reports expected conversion failures as native notices/warnings.
    // The synchronous call invokes no user callback; always restore the caller's
    // handler, including when the native operation throws.
    $diagnostic = false;
    set_error_handler(static function (int $severity, string $message) use (&$diagnostic): bool {
        $diagnostic = true;

        return true;
    }, E_NOTICE | E_WARNING);

    try {
        $result = iconv($from, $to, $value);
    } finally {
        restore_error_handler();
    }

    // Do not throw through the native call: let iconv finish its cleanup.
    if ($result === false || $diagnostic) {
        throw new InvalidArgumentException('Invalid input, unsupported encoding, or unrepresentable output.');
    }

    if (!mb_check_encoding($result, $to)) {
        throw new RuntimeException('Converter returned invalid data for the target encoding.');
    }

    return $result;
}
