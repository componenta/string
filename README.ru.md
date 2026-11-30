# Componenta String

Самостоятельная библиотека строковых операций для PHP 8.5+. Не зависит от других пакетов Componenta. Требуются расширения mbstring, intl (ICU) и iconv.

```bash
composer require componenta/string
```

Публичные функции находятся в пространстве имён `Componenta\String`. Длина и позиции выражаются в байтах, кодовых точках или графемах. Операции над Unicode требуют корректный UTF-8, не меняют глобальную кодировку и не исправляют входные данные молча.

```php
use Componenta\String\LengthUnit;
use Componenta\String\ComparisonMode;
use Componenta\String\Slugger;
use function Componenta\String\str_length;
use function Componenta\String\str_equals;
use function Componenta\String\str_snake;

str_length('Привет', LengthUnit::Byte); // 12
str_length('👨‍👩‍👧‍👦');                 // 1
str_equals('Straße', 'STRASSE', ComparisonMode::UnicodeCaseless); // true
str_snake('XMLHttpRequest'); // xml_http_request
(new Slugger())->slug('Crème brûlée'); // creme-brulee
```

- Измерение, извлечение и разбиение строк, точный поиск.
- Нормализация Unicode и явные режимы сравнения.
- Обработка пробельных символов и переносов, слов и сокращений.
- Маскирование для отображения, преобразование имён.
- Транслитерация, генерация URL-идентификаторов, перекодирование.

[Контракты API](docs/api.md) описывают точное поведение, включая отсутствующие разделители, пустые строки и недопустимые аргументы. Нормализацию и нечувствительное к регистру сравнение нельзя автоматически применять к паролям, токенам и протокольным идентификаторам. Перекодирование отклоняет необратимую замену символов, даже если системный iconv считает преобразование успешным.

Проверки: `composer test`, `composer analyse`, `composer coverage`, `composer bench`. Мутационные тесты: `composer mutation` (Bash, временная изолированная копия; штатная автозагрузка не изменяется). Для покрытия нужен Xdebug или PCOV. Проверки переносимости на Windows и macOS используют официальные данные Unicode соответствующей версии ICU. [Проверка по официальным данным Unicode](docs/conformance.md).
