<?php

declare(strict_types=1);

use function Componenta\String\str_truncate_words;
use function Componenta\String\str_words;

it('preserves lexical word boundaries and original bytes across scripts', function (string $locale, string $value, array $words, array $prefixes): void {
    expect(str_words($value, $locale))->toBe($words);

    // Independent literal prefixes, including leading punctuation,
    // combining marks, repeated words, multibyte offsets and NUL.
    foreach (['…', '', ' [cut]'] as $suffix) {
        for ($limit = 0; $limit <= count($words) + 1; ++$limit) {
            $expected = $limit >= count($words)
                ? $value
                : ($limit === 0 ? $suffix : $prefixes[$limit - 1] . $suffix);

            expect(str_truncate_words($value, $limit, $suffix, $locale))->toBe($expected);
        }
    }

    expect(str_truncate_words($value, PHP_INT_MAX, locale: $locale))->toBe($value);
})->with([
    'apostrophe and decimal' => [
        'root', "👋 — can't, 3.14! café.»,",
        ["can't", '3.14', 'café'],
        ["👋 — can't", "👋 — can't, 3.14"],
    ],
    'Thai' => [
        'th_TH', '… ไทย, ภาษา! ไทย?',
        ['ไทย', 'ภาษา', 'ไทย'],
        ['… ไทย', '… ไทย, ภาษา'],
    ],
    'Japanese' => [
        'ja_JP', '👩‍💻 東京、大阪。東京!',
        ['東京', '大阪', '東京'],
        ['👩‍💻 東京', '👩‍💻 東京、大阪'],
    ],
    'Chinese' => [
        'zh_Hans_CN', '（你好）世界！你好。',
        ['你好', '世界', '你好'],
        ['（你好', '（你好）世界'],
    ],
    'Hebrew' => [
        'he_IL', '👋 שלום, עולם! שלום.',
        ['שלום', 'עולם', 'שלום'],
        ['👋 שלום', '👋 שלום, עולם'],
    ],
    'Arabic and decimal' => [
        'ar', '— مرحبا، ١٢٣.٤٥! عالم؟',
        ['مرحبا', '١٢٣.٤٥', 'عالم'],
        ['— مرحبا', '— مرحبا، ١٢٣.٤٥'],
    ],
    'NUL and CRLF' => [
        'root', "\0é\0é!\r\nЖ",
        ['é', 'é', 'Ж'],
        ["\0é", "\0é\0é"],
    ],
    'decomposed repeated word' => [
        'root', "(e\u{0301}), e\u{0301}!",
        ["e\u{0301}", "e\u{0301}"],
        ["(e\u{0301}"],
    ],
    'no lexical words' => [
        'root', '! 👋 🇸🇪?',
        [],
        [],
    ],
]);

it('accepts a printable locale exactly at the native length limit', function (): void {
    $prefix = 'en_US@x=';
    $locale = $prefix . str_repeat('a', INTL_MAX_LOCALE_LEN - strlen($prefix));

    expect(strlen($locale))->toBe(INTL_MAX_LOCALE_LEN)
        ->and(str_words('one two', $locale))->toBe(['one', 'two'])
        ->and(str_truncate_words('one two', 1, locale: $locale))->toBe('one…')
        ->and(fn() => str_words('one two', $locale . 'a'))
        ->toThrow(InvalidArgumentException::class, 'Locale must be');
});
