# Componenta String

Standalone byte and Unicode string operations for PHP 8.5+. No Componenta runtime dependencies.

## Installation

```bash
composer require componenta/string
```

Requires PHP 8.5, mbstring, intl (ICU) and iconv. Standard PHP functions remain the preferred choice for simple byte operations. Unicode operations use explicit UTF-8; they never change process encoding or locale settings.

```php
use Componenta\String\LengthUnit;
use Componenta\String\ComparisonMode;
use Componenta\String\Slugger;
use function Componenta\String\str_length;
use function Componenta\String\str_equals;
use function Componenta\String\str_snake;

str_length('Привет', LengthUnit::Byte); // 12
str_length('👨‍👩‍👧‍👦');                 // 1 grapheme
str_equals('Straße', 'STRASSE', ComparisonMode::UnicodeCaseless); // true
str_snake('XMLHttpRequest'); // xml_http_request
(new Slugger())->slug('Crème brûlée'); // creme-brulee
```

## Contracts

All functions are in the `Componenta\String` namespace. See [API reference](docs/api.md) for signatures, edge cases and security constraints. Byte operations accept arbitrary bytes. Unicode operations reject malformed UTF-8, rather than repairing or dropping bytes. Equality modes are explicit; search never silently normalizes. Slugging and transliteration are opt-in and potentially lossy. Encoding conversion rejects non-reversible mappings, even when the native converter accepts them.

## Development

```bash
composer install
composer test
composer analyse
composer coverage  # requires a coverage driver
composer bench
composer mutation
```

The test suite includes binary inputs, malformed UTF-8, combining marks, emoji sequences, regional indicators, newline boundaries, case folding, naming, encoding conversion and adversarial search resource regressions. CI targets PHP 8.5, with additional portability and version-matched Unicode conformance checks on macOS and Windows. Mutation testing runs in an isolated temporary copy on a Bash-capable system; the package's eager function autoload is delayed only in that copy, so Pest can actually mutate functions. No production autoload files or installed dependencies are changed in the working directory. All generated mutations are reported (no covered-only filter). The [Unicode conformance runner](docs/conformance.md) checks official normalization and grapheme vectors matching the runtime ICU data version.

[Русская документация](README.ru.md) · [API](docs/api.md)
