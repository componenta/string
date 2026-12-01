# Componenta String

[English](README.md) · [Справочник API](docs/api.md)

Самостоятельная библиотека PHP для работы с двоичными строками и текстом Unicode. Позволяет явно задавать единицы измерения строк и правила сравнения, не полагаясь на неявные настройки кодировки, локали и нормализации.

Библиотека предназначена для задач, в которых важно различать байты, кодовые точки и воспринимаемые пользователем символы, а также строго контролировать обработку некорректного текста и перекодирование. Для простых побайтовых операций предпочтительны встроенные функции PHP.

## Требования

- PHP 8.5 и последующие версии ветки 8.x;
- расширения **mbstring**, **intl** (ICU) и **iconv**;
- Composer для автозагрузки.

Сторонние PHP-пакеты для работы библиотеки не требуются.

## Установка

После появления стабильного выпуска в Packagist:

```bash
composer require componenta/string
```

Установка версии в разработке непосредственно из репозитория:

```bash
composer config repositories.componenta-string vcs https://github.com/componenta/string.git
composer require componenta/string:dev-main
```

Composer автоматически загружает функции. Все публичные функции, классы и перечисления находятся в пространстве имён `Componenta\String`.

## Быстрый старт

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
str_length($text);                        // 2 графемы

str_slice($text, 1, 1);                   // '👩🏽‍💻'
str_position($text, '👩🏽‍💻');             // 1
str_position($text, 'e');                  // null: часть графемы
str_position($text, 'e', unit: LengthUnit::CodePoint); // 0

```

По умолчанию единицей измерения служит расширенный графемный кластер. Нумерация позиций начинается с нуля. Поиск выполняет буквальное сопоставление: канонически эквивалентные представления символов не приравниваются автоматически.

## Возможности

| Назначение | Публичный API |
| --- | --- |
| Проверка UTF-8 | `str_is_utf8` |
| Длина, извлечение и разбиение | `str_length`, `str_slice`, `str_chunks` |
| Буквальный поиск и разделители | `str_position`, `str_before`, `str_after`, `str_between` |
| Сравнение и нормализация | `str_equals`, `str_casefold`, `str_normalize` |
| Пробельные символы и переносы строк | `str_collapse_whitespace`, `str_normalize_line_endings`, `str_lines` |
| Сокращение и маскирование | `str_truncate`, `str_mask` |
| Разбиение на слова | `str_words`, `str_truncate_words` |
| Преобразование имён | `str_name_words`, `str_snake`, `str_kebab`, `str_pascal`, `str_camel` |
| Транслитерация и URL-идентификаторы | `TransliteratorInterface`, `IcuTransliterator`, `SluggerInterface`, `Slugger` |
| Перекодирование | `str_convert_encoding` |

### Сравнение и нормализация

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

Режимы сравнения: `Exact` (по умолчанию), `AsciiCaseless`, `UnicodeCaseless`, `Canonical` и `CanonicalCaseless`. Поддерживаются формы нормализации NFC, NFD, NFKC и NFKD. Полное приведение регистра Unicode не зависит от локали и может заменять один символ несколькими.

### Обработка текста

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

При разбиении на слова используется ICU с явно заданной локалью (по умолчанию корневой). Ограничение длины при сокращении текста включает добавляемое окончание, а ограничение количества слов учитывает только слова и числа. Если разделитель не найден, возвращается `null`, а не пустая строка.

### Имена, транслитерация и URL-идентификаторы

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

Реализацию транслитерации можно заменить через `TransliteratorInterface`. Генератор URL-идентификаторов возвращает строчные латинские буквы ASCII, цифры и разделители. Транслитерация и генерация идентификаторов могут приводить к потере информации. Уникальность и непустой результат не гарантируются.

### Перекодирование

```php
use function Componenta\String\str_convert_encoding;

str_convert_encoding("\xE9", 'ISO-8859-1', 'UTF-8'); // 'é'
bin2hex(str_convert_encoding('A', 'UTF-8', 'UTF-16LE')); // '4100'
bin2hex(str_convert_encoding('A', 'UTF-8', 'UTF-16'));   // 'feff0041'

```

Имена исходной и целевой кодировок задаются явно. Библиотека проверяет входные данные и отклоняет неподдерживаемые кодировки, непредставимые символы и преобразования, при которых целевая кодировка не сохраняет декодированную последовательность Unicode. Молчаливое удаление или транслитерация символов не запрашиваются.

При чтении UTF-16/32 без заданного порядка байтов учитывается начальная отметка порядка байтов (BOM), а при её отсутствии используется порядок от старшего байта к младшему. При записи в такие кодировки добавляется BOM. В вариантах BE/LE служебный BOM не добавляется и не удаляется. UCS-2 поддерживает только скалярные значения основной многоязычной плоскости. Подробности и различия между платформами описаны в [контракте перекодирования](docs/api.md#encoding).

## Гарантии и ограничения

- Операции над Unicode отклоняют некорректный UTF-8 исключением `InvalidArgumentException`. Побайтовые операции принимают любые байты и могут намеренно нарушать структуру UTF-8.
- Недопустимые аргументы, отсутствие совпадений и ошибки обработки различаются. Ошибки обработки Unicode представлены исключением `RuntimeException`; сохраняются ограничения нативных расширений и доступной памяти.
- Для длинных подстрок используются ограниченные нативные поиски и линейный алгоритм буквального поиска; при необходимости дополнительная память пропорциональна длине искомой подстроки.
- Библиотека не меняет настройки кодировки или локали приложения. Результаты отдельных Unicode-преобразований зависят от версий данных PHP, ICU и PCRE.
- Маскирование, нормализация и генерация URL-идентификаторов не являются средствами обезличивания, защиты или проверки допустимости идентификаторов. Для секретных значений необходимо использовать предусмотренные протоколом правила и сравнение с постоянным временем выполнения.

Полные сигнатуры, правила и граничные случаи приведены в [справочнике API](docs/api.md).

## Разработка

```bash
composer install
composer test
composer analyse
composer coverage
composer bench
composer mutation
```

Для проверки покрытия и мутационного тестирования требуется Xdebug или PCOV; мутационный запуск дополнительно требует Bash. CI проверяет PHP 8.5 на Linux, Windows и macOS, включая официальные наборы Unicode соответствующих версий, полное приведение регистра, независимые проверки перекодирования и ограничения ресурсов поиска. [Подробнее о проверках и их воспроизведении](docs/conformance.md).

## Лицензия

[MIT](LICENSE).
