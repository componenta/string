# Componenta String

[![CI](https://github.com/componenta/string/actions/workflows/ci.yml/badge.svg)](https://github.com/componenta/string/actions/workflows/ci.yml) [![Unicode conformance](https://github.com/componenta/string/actions/workflows/conformance.yml/badge.svg)](https://github.com/componenta/string/actions/workflows/conformance.yml) [![Portability](https://github.com/componenta/string/actions/workflows/portability.yml/badge.svg)](https://github.com/componenta/string/actions/workflows/portability.yml)

[Русская документация](README.ru.md) · [API reference](docs/api.md)

A standalone PHP library for working with binary strings and Unicode text. It makes the units of string operations and the rules of text comparison explicit, rather than relying on implicit encoding, locale or normalization settings.

Use it when an operation must distinguish bytes, Unicode code points and user-perceived characters, or when text conversion needs a defined behavior for malformed input and unrepresentable characters. For simple byte operations, prefer PHP's native string functions.

## Requirements

- PHP 8.5 or later within the 8.x series;
- extensions: **mbstring**, **intl** (ICU) and **iconv**;
- Composer for autoloading.

No third-party PHP packages are required at runtime.

## Installation

Once a stable release is available through Packagist:

```bash
composer require componenta/string
```

To use the development version directly from this repository:

```bash
composer config repositories.componenta-string vcs https://github.com/componenta/string.git
composer require componenta/string:dev-main
```

Composer loads the functions automatically. All public symbols are in the `Componenta\String` namespace.

## Quick start

```php
<?php

require 'vendor/autoload.php';

use Componenta\String\LengthUnit;
use function Componenta\String\str_length;
use function Componenta\String\str_position;
use function Componenta\String\str_slice;

$text = "e\u{0301}👩🏽‍💻";

str_length($text, LengthUnit::Byte);      // 18
str_length($text, LengthUnit::CodePoint); // 6
str_length($text);                        // 2 grapheme clusters

str_slice($text, 1, 1);                   // '👩🏽‍💻'
str_position($text, '👩🏽‍💻');             // 1
str_position($text, 'e');                  // null: partial grapheme
str_position($text, 'e', unit: LengthUnit::CodePoint); // 0

```

The default unit is an extended grapheme cluster. Positions are zero-based. Searching is literal; canonically equivalent spellings are not silently treated as identical.

## Features

| Area | Public API |
| --- | --- |
| UTF-8 validation | `str_is_utf8` |
| Length, ranges and chunks | `str_length`, `str_slice`, `str_chunks` |
| Literal search and extraction | `str_position`, `str_before`, `str_after`, `str_between` |
| Equality and normalization | `str_equals`, `str_casefold`, `str_normalize` |
| Whitespace and line endings | `str_collapse_whitespace`, `str_normalize_line_endings`, `str_lines` |
| Truncation and masking | `str_truncate`, `str_mask` |
| Word segmentation | `str_words`, `str_truncate_words` |
| Naming conventions | `str_name_words`, `str_snake`, `str_kebab`, `str_pascal`, `str_camel` |
| Transliteration and slugs | `TransliteratorInterface`, `IcuTransliterator`, `SluggerInterface`, `Slugger` |
| Character encoding conversion | `str_convert_encoding` |

### Equality and normalization

```php
use Componenta\String\ComparisonMode;
use Componenta\String\NormalizationForm;
use function Componenta\String\str_equals;
use function Componenta\String\str_normalize;

str_equals('Straße', 'STRASSE'); // false
str_equals('Straße', 'STRASSE', ComparisonMode::UnicodeCaseless); // true

str_equals("e\u{0301}", 'é', ComparisonMode::Canonical); // true
str_normalize("e\u{0301}"); // 'é'
str_normalize('①', NormalizationForm::NFKC); // '1'

```

Comparison modes: `Exact` (default), `AsciiCaseless`, `UnicodeCaseless`, `Canonical` and `CanonicalCaseless`. Normalization supports NFC, NFD, NFKC and NFKD. Full Unicode case folding is independent of locale and can expand characters.

### Text processing

```php
use function Componenta\String\str_before;
use function Componenta\String\str_between;
use function Componenta\String\str_collapse_whitespace;
use function Componenta\String\str_mask;
use function Componenta\String\str_truncate;
use function Componenta\String\str_truncate_words;

str_before('a:b:c', ':', last: true);       // 'a:b'
str_between('a [text] b', '[', ']');        // 'text'
str_collapse_whitespace(" a\t  b\n");       // 'a b'
str_truncate('Hello world', 6);             // 'Hello…'
str_truncate_words('Hello, world! Again.', 2); // 'Hello, world…'
str_mask('1234567890', 2, 2);               // '12******90'

```

Word segmentation uses ICU with an explicit locale (root by default). A character truncation limit includes the suffix; a word limit counts only lexical words. Missing delimiters return `null`, not an empty string.

### Names, transliteration and slugs

```php
use Componenta\String\IcuTransliterator;
use Componenta\String\Slugger;
use function Componenta\String\str_camel;
use function Componenta\String\str_snake;

str_snake('XMLHttpRequest2FA'); // 'xml_http_request2_fa'
str_camel('XMLHttpRequest2FA'); // 'xmlHttpRequest2Fa'

$transliterator = new IcuTransliterator('Latin-ASCII');
$transliterator->transliterate('Crème brûlée'); // 'Creme brulee'

$slugger = new Slugger($transliterator, separator: '-');
$slugger->slug('Crème brûlée!'); // 'creme-brulee'

```

The transliterator can be replaced via `TransliteratorInterface`. The slugger produces lowercase ASCII letters, digits and separators. Transliteration and slug generation can lose information; slugs are not guaranteed to be unique or nonempty.

### Encoding conversion

```php
use function Componenta\String\str_convert_encoding;

str_convert_encoding("\xE9", 'ISO-8859-1', 'UTF-8'); // 'é'
bin2hex(str_convert_encoding('A', 'UTF-8', 'UTF-16LE')); // '4100'
bin2hex(str_convert_encoding('A', 'UTF-8', 'UTF-16'));   // 'feff0041'

```

Encoding names must be explicit. The converter validates the input and rejects unsupported encodings, unrepresentable output and destination mappings that do not preserve the decoded Unicode sequence. It never requests silent character removal or transliteration.

Generic UTF-16/32 consumes an optional byte order mark (BOM) on input and defaults to big-endian without it. Generic output uses big-endian with a BOM. Explicit BE/LE forms neither consume nor insert a transport BOM. UCS-2 is restricted to BMP scalar values. See the [encoding contract](docs/api.md#encoding) for supported aliases and platform differences.

## Behavioral guarantees and limits

- Unicode operations reject malformed UTF-8 with `InvalidArgumentException`. Byte operations accept arbitrary bytes; byte slicing may deliberately produce invalid UTF-8.
- Invalid arguments are distinguished from absent matches and processing failures. Unicode processing failures use `RuntimeException`; native resource limits still apply.
- Long literal searches use bounded native anchors and a linear-time byte-search fallback, with memory proportional to the needle when a prefix table is needed.
- The library does not change application encoding or locale configuration. Unicode results can depend on the installed PHP, ICU and PCRE data versions.
- Masking, slugging and normalization are not anonymization, security sanitization or identifier validation. Use protocol-specific rules and constant-time comparisons for secrets.

See the [complete API reference](docs/api.md) for signatures, edge cases and exact semantics.

## Development

```bash
composer install
composer test
composer analyse
composer coverage
composer bench
composer mutation
```

Coverage and mutation testing require Xdebug or PCOV; the mutation runner also requires Bash. CI tests PHP 8.5 on Linux, Windows and macOS. It includes official version-matched Unicode normalization and grapheme data, full case folding, scalar encoding oracles, malformed input cases, and search resource regressions. See [verification and reproducibility](docs/conformance.md).

## License

[MIT](LICENSE).
