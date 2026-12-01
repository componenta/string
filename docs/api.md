# Public API

Namespace: `Componenta\String`. PHP 8.5, mbstring, intl, iconv. No Componenta dependencies.

## Common behavior

The byte unit and exact/ASCII-caseless equality accept arbitrary PHP strings, including NUL and malformed UTF-8. All Unicode operations validate every UTF-8 argument, including suffixes, even if an operation would otherwise return early. Delimiter extraction is byte-exact. No implicit scalar coercion is performed inside the package; normal PHP caller strict-types rules apply. Negative counts and empty required delimiters are invalid. Input/argument errors use `InvalidArgumentException`; an underlying processing failure uses `RuntimeException` (native resource limits may also raise native errors).

Unicode data and segmentation depend on installed PHP/ICU/PCRE versions; do not treat transliteration, slugging, or Unicode name conversion as a stable cross-runtime persistence format. The library uses ICU extended grapheme segmentation, Unicode normalization and mbstring case mapping; no custom Unicode tables are maintained.

## Units

`LengthUnit::Byte`, `CodePoint`, `Grapheme` (default). Graphemes are extended grapheme clusters, not terminal column widths. Combining marks, emoji ZWJ sequences and CRLF can be part of a single grapheme.

| Function | Contract |
|---|---|
| `str_is_utf8(string $value): bool` | Tests validity, including empty input. |
| `str_length(string $value, LengthUnit $unit = Grapheme): int` | Number of units. |
| `str_slice(string $value, int $offset, ?int $length = null, LengthUnit $unit = Grapheme): string` | Nonnegative offset and length; null means remainder. Out of bounds clamps; zero length yields empty. |
| `str_chunks(string $value, int $size = 1, LengthUnit $unit = Grapheme): array` | Positive chunk size; list of nonempty chunks; final chunk may be shorter; empty input gives []. |
| `str_position(string $value, string $needle, int $offset = 0, LengthUnit $unit = Grapheme): ?int` | Exact first match from a nonnegative offset. Returns zero-based position or null. Empty needle matches offset if in bounds, including the end. Grapheme mode requires both match boundaries. |

Empty slices, whole-range slices and single whole-string chunks bypass unnecessary Unicode segmentation when byte lengths suffice. Truncation also skips segmentation for zero limits or limits at least as large as the input byte length. UTF-8 validation still runs before these fast paths. Byte slices and byte truncation can intentionally produce malformed UTF-8. Unlike ICU collation search, grapheme search does not equate canonical spellings or ignore variation selectors. Code-point search can match part of a grapheme. Grapheme search uses native byte search and an ASCII fast path (except CRLF). Repeated rejected matches traverse ICU boundaries in increasing order without building a full grapheme array. For longer needles, the fallback after the initial rejected byte match uses a single overlapping KMP scan with a compact prefix table (four bytes per needle byte), preventing repeated preprocessing and comparison of the same long prefix. All public literal searches, including first/last delimiter extraction and byte/code-point search, limit native searches to fixed-size anchors for long needles. They verify at most one full candidate before a linear fallback; after a rejected candidate, a complementary fixed-size anchor can rule out the remaining range without allocating a prefix table. The short-needle native path is retained. The prefix table requires four bytes per needle byte when a fallback is needed. Native ICU processing and allocation limits still apply. Case-folded positions are deliberately not exposed: full folding can expand a code point and would require an explicit mapping to original offsets.

## Equality and normalization

`str_normalize(string $value, NormalizationForm $form = NFC): string` supports NFC, NFD, NFKC and NFKD. Compatibility normalization can change meaning.

`str_casefold(string $value): string` performs full default Unicode case folding (not lowercase, not locale-specific).

`str_equals(string $left, string $right, ComparisonMode $mode = Exact): bool`:

| Mode | Meaning |
|---|---|
| Exact | Byte-for-byte equality; no coercion |
| AsciiCaseless | Binary-safe ASCII case-insensitive equality |
| UnicodeCaseless | Full default Unicode case folding (D144), no normalization |
| Canonical | NFD equality |
| CanonicalCaseless | NFD of full case folding of NFD, Unicode D145 |

None implements locale-aware collation, confusable detection, identifier preparation, or constant-time secret comparison. Use the domain protocol or `hash_equals` for secrets where appropriate.

## Extraction and text

| Function | Contract |
|---|---|
| `str_before(string $value, string $delimiter, bool $last = false): ?string` | Before first (or last) delimiter. |
| `str_after(string $value, string $delimiter, bool $last = false): ?string` | After first (or last) delimiter. |
| `str_between(string $value, string $opening, string $closing): ?string` | Between first opening and first closing after opening. Not a nested grammar parser. |
| `str_collapse_whitespace(string $value, bool $trim = true): string` | Replaces Unicode White_Space runs with ASCII spaces. Optionally trims resulting edge spaces. ZWSP and BOM are not whitespace. |
| `str_normalize_line_endings(string $value): string` | CRLF, CR, VT, FF, NEL, LS, PS to LF. |
| `str_lines(string $value): array` | Splits normalized hard line endings; retains empty and trailing lines. Empty input yields ['']. |
| `str_truncate(string $value, int $limit, string $suffix = '…', LengthUnit $unit = Grapheme): string` | Nonnegative total limit including suffix. Input fitting limit is unchanged. If suffix consumes budget, returns only its fitting prefix. |
| `str_mask(string $value, int $visiblePrefix = 0, int $visibleSuffix = 0, string $mask = '*'): string` | Replaces hidden graphemes with one mask code point each. If requested visible ranges cover all input, masks everything. Mask must be one Unicode code point in the ICU letter, number, punctuation or symbol general categories; validation is independent of PCRE configuration. |
| `str_words(string $value, string $locale = 'root'): array` | ICU lexical word segments (including numbers), excludes nonword punctuation and whitespace. |
| `str_truncate_words(string $value, int $limit, string $suffix = '…', string $locale = 'root'): string` | If there are more words than limit, preserves bytes through the last retained word and appends suffix. Zero returns suffix if any words exist. Punctuation-only input and input fitting word budget remain unchanged. |

Extractors return null for missing delimiters and '' for an existing empty result. All delimiters must be nonempty; matching is literal bytes. Word segmentation uses ICU's requested locale (root by default, not process locale); Locale identifiers must be nonempty printable ASCII strings, without whitespace/control bytes, and must fit PHP's INTL_MAX_LOCALE_LEN. ICU can fall back for unsupported locale identifiers. Word limit excludes suffix and is not a character limit. Concatenating graphemes may change their visual segmentation. Masking is display-only, not anonymization; it leaks length, can reveal selected portions, and is not sufficient for credentials or private logs.

## Naming, transliteration and slugs

`str_name_words(string $value): array` NFC-normalizes and splits at non-letter/number/mark runs, lower/digit-to-upper transitions and acronym-to-title transitions. Marks stay attached where possible. Digits stay with preceding text until a digit-to-uppercase transition. This is a naming convention, not natural-language word segmentation.

`str_snake`, `str_kebab`, `str_pascal`, `str_camel` each accept a UTF-8 string and return a transformed string. Lowercasing and title-casing are Unicode default mappings. Empty or separator-only input returns empty. No promise of reversible or valid language identifiers.

`TransliteratorInterface::transliterate(string $value): string` maps valid UTF-8 to valid UTF-8. `IcuTransliterator::__construct(string $id = 'Any-Latin; Latin-ASCII')` accepts a trusted, nonempty valid UTF-8 ICU transform identifier without NUL and reuses the created transform. Both interfaces require valid UTF-8 input; processing errors are reported as runtime exceptions. The ICU implementation translates native errors into its documented exceptions during construction and transformation, including when legacy intl.error_level diagnostics or intl.use_exceptions are enabled. The caller's error handler and ini settings are preserved. Custom implementations must fulfill the same contract.

`SluggerInterface::slug(string $value): string` produces an ASCII slug. `Slugger::__construct(?TransliteratorInterface $transliterator = null, string $separator = '-')` uses ICU by default. Only '-' and '_' separators are accepted. NFC-normalize, transliterate, lowercase ASCII and collapse non-ASCII-alphanumeric runs; trim separators. Empty result is valid. Slugs are not unique, reversible, or a security control. Persist generated slugs rather than recomputing after ICU upgrades.

## Encoding

`str_convert_encoding(string $value, string $from, string $to): string` uses iconv with explicit encoding names recognized by both iconv and mbstring after alias resolution. Input and output are validated with mbstring using the concrete encoding selected for iconv, preventing acceptance of malformed UTF-8 even on permissive iconv implementations. The source is decoded to valid UTF-8 according to the native iconv mapping, then encoded into the destination. The destination must decode back to exactly the same Unicode sequence. Non-reversible legacy mappings are rejected even if iconv reports success. This is character preservation, not byte preservation: different byte spellings of the same text (e.g. stateful escape sequences) can change. Modifiers such as //IGNORE and //TRANSLIT are rejected. Transfer formats such as Base64, quoted-printable, HTML entities and uuencode (including their mbstring aliases) are not character encodings and are rejected before calling the native libraries, without emitting mbstring deprecations. Unsupported encodings, malformed input or unrepresentable output cause an exception; no silent recovery is requested. Native iconv conversion notices and warnings are captured by a scoped error handler restored in finally, then translated to argument exceptions after the native call returns. No application error handler is retained or changed after the call. Supported names and legacy decoding mappings depend on the platform's iconv implementation; mbstring is used for validation, not as the mapping authority. The method does not guess encodings.

For UTF-16 and UTF-32 without an explicit byte order (including utf16/utf32 aliases), a leading BOM selects byte order and is consumed; without BOM the source is big-endian. Generic output is always big-endian with one transport BOM, including empty input. Explicit LE/BE variants never consume or insert a BOM; U+FEFF is ordinary data in them. UCS-4 and its aliases follow the same UTF-32 scalar-only rules, rejecting values outside Unicode. UCS-2 and its aliases use the same BOM policy as UTF-16 but enforce the UCS-2 BMP-only scalar repertoire independently of the native converter: lone surrogates and surrogate pairs are rejected, even on implementations that otherwise interpret UCS-2 as UTF-16. Historical byte2be/le and byte4be/le aliases map to explicit byte orders. Legacy charset mappings other than these explicitly defined Unicode encodings remain platform-dependent.

## References

- [PHP string functions](https://www.php.net/manual/en/ref.strings.php)
- [PHP mbstring](https://www.php.net/manual/en/book.mbstring.php)
- [PHP intl](https://www.php.net/manual/en/book.intl.php)
- [PHP grapheme search and locale behavior](https://www.php.net/manual/en/function.grapheme-strpos.php)
- [Unicode UAX #15: Normalization Forms](https://www.unicode.org/reports/tr15/)
- [Unicode UAX #29: Text Segmentation](https://www.unicode.org/reports/tr29/)
- [Unicode Core Specification, §3.13: Default Case Algorithms](https://www.unicode.org/versions/Unicode17.0.0/core-spec/chapter-3/)
- [ICU Boundary Analysis](https://unicode-org.github.io/icu/userguide/boundaryanalysis/)
