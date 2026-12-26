<?php

declare(strict_types=1);

use Componenta\String\LengthUnit;
use function Componenta\String\str_after;
use function Componenta\String\str_before;
use function Componenta\String\str_between;
use function Componenta\String\str_collapse_whitespace;
use function Componenta\String\str_convert_encoding;
use function Componenta\String\str_length;
use function Componenta\String\str_lines;
use function Componenta\String\str_mask;
use function Componenta\String\str_normalize_line_endings;
use function Componenta\String\str_truncate;
use function Componenta\String\str_truncate_words;
use function Componenta\String\str_words;

it('extracts literal delimiters without confusing absence and empty results', function (): void {
    expect(str_before('a:b:c', ':'))->toBe('a')
        ->and(str_before('a:b:c', ':', last: true))->toBe('a:b')
        ->and(str_after('a:b:c', ':'))->toBe('b:c')
        ->and(str_after('a:b:c', ':', last: true))->toBe('c')
        ->and(str_before(':a', ':'))->toBe('')
        ->and(str_after('a:', ':'))->toBe('')
        ->and(str_before('abc', ':'))->toBeNull()
        ->and(str_after('abc', ':'))->toBeNull()
        ->and(str_between(']x[a]b[c]', '[', ']'))->toBe('a')
        ->and(str_between('a[]b', '[', ']'))->toBe('')
        ->and(str_between('x[a', '[', ']'))->toBeNull()
        ->and(str_between('a]', '[', ']'))->toBeNull()
        ->and(str_between('::', ':', ':'))->toBe('')
        ->and(str_after("\xFF\0x", "\0"))->toBe('x');
    expect(fn() => str_before('a', ''))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_after('a', ''))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_between('a', '', ']'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_between('a', '[', ''))->toThrow(InvalidArgumentException::class);
});

it('normalizes only Unicode whitespace and hard line breaks', function (): void {
    $value = "\t\u{00A0}a\u{2003}\u{0085}b\r\n\u{2028}c\u{3000}";
    expect(str_collapse_whitespace($value))->toBe('a b c')
        ->and(str_collapse_whitespace($value, false))->toBe(' a b c ')
        ->and(str_collapse_whitespace("a\u{200B}b\u{FEFF}"))->toBe("a\u{200B}b\u{FEFF}")
        ->and(str_collapse_whitespace("\t \n"))->toBe('')
        ->and(str_normalize_line_endings("a\r\nb\rc\vd\fe\u{0085}f\u{2028}g\u{2029}h"))->toBe("a\nb\nc\nd\ne\nf\ng\nh")
        ->and(str_lines("a\r\n\r\nb\n"))->toBe(['a', '', 'b', ''])
        ->and(str_lines(''))->toBe(['']);
    expect(fn() => str_collapse_whitespace("\xFF"))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_lines("\xFF"))->toThrow(InvalidArgumentException::class);
});

it('rejects invalid encoding names before calling a native converter', function (string $encoding): void {
    $diagnostic = 'Encoding names must be explicit, without conversion modifiers.';

    expect(fn () => str_convert_encoding('text', $encoding, 'UTF-8'))
        ->toThrow(InvalidArgumentException::class, $diagnostic)
        ->and(fn () => str_convert_encoding('text', 'UTF-8', $encoding))
        ->toThrow(InvalidArgumentException::class, $diagnostic);
})->with([
    'punctuation before the name' => ['-UTF-8'],
    'conversion modifier after the name' => ['UTF-8//IGNORE'],
    'empty name' => [''],
]);

it('truncates using a total budget including the suffix', function (): void {
    expect(str_truncate("a👩🏽‍💻e\u{0301}z", 3))->toBe('a👩🏽‍💻…')
        ->and(str_truncate("a👩🏽‍💻e\u{0301}z", 2, ''))->toBe('a👩🏽‍💻')
        ->and(str_truncate('abc', 3))->toBe('abc')
        ->and(str_truncate('éé', 2, '!'))->toBe('éé')
        ->and(str_truncate('abc', 0))->toBe('')
        ->and(str_truncate('abcd', 1, '...'))->toBe('.')
        ->and(str_truncate('abcd', 2, '..'))->toBe('..')
        ->and(str_truncate("éé", 2, '', LengthUnit::Byte))->toBe('é')
        ->and(str_truncate("éé", 1, '', LengthUnit::Byte))->toBe("\xC3")
        ->and(str_truncate("e\u{0301}z", 2, '', LengthUnit::CodePoint))->toBe("e\u{0301}");
    expect(fn() => str_truncate('a', -1))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_truncate('a', 10, "\xFF"))->toThrow(InvalidArgumentException::class);
});

it('does not exceed the truncation budget on diverse boundaries', function (): void {
    foreach (['🇸🇪🇷🇺🇦', "a\r\nb", "e\u{0301}👨‍👩‍👧‍👦z", 'abcdef'] as $value) {
        foreach (LengthUnit::cases() as $unit) {
            foreach (['', '…', '🇸', "\u{0301}", "\n", 'abc'] as $suffix) {
                for ($limit = 0; $limit <= 5; ++$limit) {
                    expect(str_length(str_truncate($value, $limit, $suffix, $unit), $unit))->toBeLessThanOrEqual($limit);
                }
            }
        }
    }
});

it('masks by grapheme and never reveals all through overlapping visible ranges', function (): void {
    expect(str_mask('abcdef', 2, 2))->toBe('ab**ef')
        ->and(str_mask('abc', 2, 2))->toBe('***')
        ->and(str_mask('abc', 1, 2))->toBe('***')
        ->and(str_mask('abc', 2, 1))->toBe('***')
        ->and(str_mask('abc', 0, 3))->toBe('***')
        ->and(str_mask('abc', 3, 0))->toBe('***')
        ->and(str_mask('abc', PHP_INT_MAX, PHP_INT_MAX))->toBe('***')
        ->and(str_mask("e\u{0301}👩🏽‍💻z", 1, 1, '•'))->toBe("e\u{0301}•z")
        ->and(str_mask('abc'))->toBe('***')
        ->and(str_mask(''))->toBe('')
        ->and(str_mask('abc', 0, 1))->toBe('**c');
    foreach (['', 'ab', "\u{0301}", ' ', "\0", "\xFF"] as $invalid) {
        expect(fn() => str_mask('abc', mask: $invalid))->toThrow(InvalidArgumentException::class);
    }
    expect(fn() => str_mask('abc', -1))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_mask('abc', 0, -1))->toThrow(InvalidArgumentException::class);
});

it('segments words with ICU and preserves original prefix bytes', function (): void {
    expect(str_words("Hello, мир! 42."))->toBe(['Hello', 'мир', '42'])
        ->and(str_words('! 👋 ?'))->toBe([])
        ->and(str_words(''))->toBe([])
        ->and(str_truncate_words('  Hello,  мир! 42.', 2))->toBe('  Hello,  мир…')
        ->and(str_truncate_words('  Hello,  мир!', 2))->toBe('  Hello,  мир!')
        ->and(str_truncate_words('Hello', 0))->toBe('…')
        ->and(str_truncate_words('!!!', 0))->toBe('!!!')
        ->and(str_truncate_words('', 0))->toBe('');
    expect(fn() => str_words('a', ''))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_words("\xFF"))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_truncate_words('a', -1))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_truncate_words('a', 1, "\xFF"))->toThrow(InvalidArgumentException::class);
});

it('converts encodings without silently discarding data', function (): void {
    expect(str_convert_encoding("\xE9", 'ISO-8859-1', 'UTF-8'))->toBe('é')
        ->and(str_convert_encoding('é', 'UTF-8', 'ISO-8859-1'))->toBe("\xE9")
        ->and(str_convert_encoding('', 'UTF-8', 'UTF-8'))->toBe('');
    expect(fn() => str_convert_encoding('é', 'UTF-8', 'ASCII'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_convert_encoding("\xFF", 'UTF-8', 'UTF-8'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_convert_encoding('é', 'UTF-8', 'ASCII//IGNORE'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_convert_encoding('é', '', 'UTF-8'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_convert_encoding('a', 'NONEXISTENT-ENCODING', 'UTF-8'))->toThrow(InvalidArgumentException::class);
});

it('restores the application error handler after successful and failed encoding conversion', function (): void {
    $handler = static function (int $severity, string $message): bool {
        throw new LogicException('Unexpected application diagnostic: ' . $message);
    };

    set_error_handler($handler);

    try {
        expect(str_convert_encoding('é', 'UTF-8', 'ISO-8859-1'))->toBe("\xE9")
            ->and(get_error_handler())->toBe($handler);
        expect(fn() => str_convert_encoding('é', 'UTF-8', 'ASCII'))->toThrow(InvalidArgumentException::class);
        expect(get_error_handler())->toBe($handler);
        expect(fn() => trigger_error('handler is active', E_USER_WARNING))->toThrow(LogicException::class);
    } finally {
        restore_error_handler();
    }
});

it('rejects invalid Unicode scalars even when iconv accepts them', function (): void {
    foreach (["\xF8\x88\x80\x80\x80", "\xF4\x90\x80\x80", "\xED\xA0\x80"] as $invalid) {
        expect(fn() => str_convert_encoding($invalid, 'UTF-8', 'UTF-8'))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_convert_encoding($invalid, 'UTF8', 'UTF-8'))->toThrow(InvalidArgumentException::class);
    }

    expect(str_convert_encoding("\x3D\xD8\x00\xDE", 'UTF-16LE', 'UTF-8'))->toBe('😀')
        ->and(str_convert_encoding('😀', 'UTF-8', 'UTF-16LE'))->toBe("\x3D\xD8\x00\xDE")
        ->and(fn() => str_convert_encoding("\x00\xD8", 'UTF-16LE', 'UTF-8'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_convert_encoding('a', 'UTF-8', 'NONEXISTENT-ENCODING'))->toThrow(InvalidArgumentException::class);
});

it('validates input and suffix before zero-budget and no-op branches', function (): void {
    expect(fn() => str_truncate("\xFF", 100))->toThrow(InvalidArgumentException::class, 'Expected valid UTF-8.')
        ->and(fn() => str_truncate("\xFF", 0))->toThrow(InvalidArgumentException::class, 'Expected valid UTF-8.')
        ->and(fn() => str_mask("\xFF"))->toThrow(InvalidArgumentException::class, 'Expected valid UTF-8.')
        ->and(fn() => str_mask('', mask: "\xFF"))->toThrow(InvalidArgumentException::class, 'Expected valid UTF-8.')
        ->and(fn() => str_truncate_words("\xFF", 0))->toThrow(InvalidArgumentException::class, 'Expected valid UTF-8.')
        ->and(fn() => str_truncate_words('abc', 1, locale: ''))->toThrow(InvalidArgumentException::class);
});

it('distinguishes invalid encoding names from native conversion failures', function (): void {
    foreach (['', 'UTF-8//IGNORE', "UTF-8\0", ' UTF-8', 'UTF-8/'] as $name) {
        expect(fn() => str_convert_encoding('a', $name, 'UTF-8'))
            ->toThrow(InvalidArgumentException::class, 'Encoding names must be explicit')
            ->and(fn() => str_convert_encoding('a', 'UTF-8', $name))
            ->toThrow(InvalidArgumentException::class, 'Encoding names must be explicit');
    }
    expect(str_convert_encoding('x', 'UTF-8', 'UTF-32LE'))->toBe("x\0\0\0")
        ->and(str_convert_encoding('x', 'UTF-8', 'UTF-16LE'))->toBe("x\0");
});

it('does not emit native conversion diagnostics or leave a PHP last error', function (): void {
    $display = ini_get('display_errors');
    $log = ini_get('log_errors');
    $reporting = error_reporting();
    ini_set('display_errors', '1');
    ini_set('log_errors', '0');
    ob_start();

    try {
        foreach ([E_ALL, 0] as $level) {
            error_reporting($level);
            error_clear_last();
            try {
                str_convert_encoding('é', 'UTF-8', 'ASCII');
                throw new LogicException('Expected an unrepresentable character to be rejected.');
            } catch (InvalidArgumentException $exception) {
                // Capture before performing any assertion or subsequent native
                // operation. A handler that returns false can set this even
                // when reporting is disabled and no text appears in output.
                $lastError = error_get_last();
                $output = ob_get_contents();
                expect($exception->getMessage())->not->toBe('')
                    ->and($lastError)->toBeNull()
                    ->and($output)->toBe('');
            }
        }
    } finally {
        error_clear_last();
        error_reporting($reporting);
        ob_end_clean();
        ini_set('display_errors', (string) $display);
        ini_set('log_errors', (string) $log);
    }
});

it('reports PCRE resource exhaustion instead of returning altered text', function (): void {
    $old = ini_get('pcre.backtrack_limit');
    try {
        ini_set('pcre.backtrack_limit', '0');
        expect(fn() => str_collapse_whitespace('a  b'))
            ->toThrow(RuntimeException::class, 'Unicode pattern failed: Backtrack limit exhausted');
    } finally {
        ini_set('pcre.backtrack_limit', (string) $old);
    }
});

it('rejects invalid locale bytes and lengths before calling ICU', function (): void {
    foreach (['', "root\0tr", "root\n", "en_US ", '中文', "\xFF", str_repeat('a', INTL_MAX_LOCALE_LEN + 1)] as $locale) {
        expect(fn() => str_words('', $locale))->toThrow(InvalidArgumentException::class, 'Locale must be')
            ->and(fn() => str_truncate_words('', 0, locale: $locale))->toThrow(InvalidArgumentException::class, 'Locale must be');
    }
    expect(str_words('one two', 'en-US'))->toBe(['one', 'two'])
        ->and(str_words('one two', 'en_US@calendar=gregorian'))->toBe(['one', 'two']);
});

it('reports a real PCRE split error when name segmentation exhausts the configured budget', function (): void {
    $old = ini_get('pcre.backtrack_limit');
    try {
        ini_set('pcre.backtrack_limit', '0');
        // Neither case-transition expression can match this input, but the
        // separator expression requires a matching attempt.
        expect(fn() => \Componenta\String\str_name_words('---'))
            ->toThrow(RuntimeException::class, 'Unable to split name: Backtrack limit exhausted');
    } finally {
        ini_set('pcre.backtrack_limit', (string) $old);
    }
});

it('does not depend on PCRE limits when checking encoding and locale identifiers', function (): void {
    $old = ini_get('pcre.backtrack_limit');
    try {
        ini_set('pcre.backtrack_limit', '0');
        expect(str_convert_encoding('é', 'UTF-8', 'ISO-8859-1'))->toBe("\xE9")
            ->and(str_words('one two', 'en-US'))->toBe(['one', 'two'])
            ->and(str_truncate_words('one two', 1, locale: 'en-US'))->toBe('one…');
        expect(fn() => str_convert_encoding('x', 'UTF-8//IGNORE', 'UTF-8'))
            ->toThrow(InvalidArgumentException::class, 'Encoding names must be explicit');
        expect(fn() => str_words('one two', "en-US\0"))
            ->toThrow(InvalidArgumentException::class, 'Locale must be');
        expect(str_mask('secret', mask: '*'))->toBe('******')
            ->and(fn() => str_mask('secret', mask: ' '))->toThrow(InvalidArgumentException::class);
    } finally {
        ini_set('pcre.backtrack_limit', (string) $old);
    }
});

it('preserves binary NULs and Unicode scalar boundaries in lossless encodings', function (): void {
    $value = "\0\x7F\u{0080}\u{07FF}\u{0800}\u{D7FF}\u{E000}\u{FFFF}\u{10000}\u{10FFFF}";
    foreach (['UTF-8', 'UTF-16LE', 'UTF-16BE', 'UTF-32LE', 'UTF-32BE'] as $encoding) {
        $encoded = str_convert_encoding($value, 'UTF-8', $encoding);
        expect($encoded)->toBe(mb_convert_encoding($value, $encoding, 'UTF-8'))
            ->and(str_convert_encoding($encoded, $encoding, 'UTF-8'))->toBe($value);
    }
});

it('enforces explicit delimiters and default arguments for ordinary calls', function (): void {
    expect(\Componenta\String\str_chunks('abc'))->toBe(['a', 'b', 'c'])
        ->and(\Componenta\String\str_position('aba', 'a'))->toBe(0)
        ->and(str_before('a:b:c', ':'))->toBe('a')
        ->and(str_after('a:b:c', ':'))->toBe('b:c')
        ->and(str_collapse_whitespace(" a \t b "))->toBe('a b')
        ->and(str_mask('secret'))->toBe('******')
        ->and(str_truncate('abcd', 2))->toBe('a…');
});

it('accepts exactly the Unicode general categories promised for masking', function (): void {
    foreach (['A', 'a', 'ǅ', 'ʰ', '中', '9', 'Ⅳ', '²', '-', '(', ')', '_', '!', '‘', '’', '+', '€', '^', '¨', '★'] as $mask) {
        expect(str_mask("e\u{0301}x", mask: $mask))->toBe($mask . $mask);
    }

    foreach (["\u{0301}", "\u{0903}", "\u{20DD}", "\u{200D}", "\u{E000}", "\u{0378}", "\u{00A0}", "\n", '', 'ab'] as $mask) {
        expect(fn() => str_mask('x', mask: $mask))->toThrow(InvalidArgumentException::class);
    }
});

it('decodes generic Unicode encodings with a deterministic big-endian default and optional BOM', function (): void {
    foreach (['UTF-16', 'utf16', 'uTf-16'] as $name) {
        expect(str_convert_encoding("\x00\x41", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding("\xFE\xFF\x00\x41", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding("\xFF\xFE\x41\x00", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding('A', 'UTF-8', $name))->toBe("\xFE\xFF\x00\x41")
            ->and(str_convert_encoding("\xFE\xFF", $name, 'UTF-8'))->toBe('')
            ->and(str_convert_encoding('', 'UTF-8', $name))->toBe("\xFE\xFF");
    }

    foreach (['UTF-32', 'utf32', 'UCS-4', 'ucs4', 'ISO-10646-UCS-4'] as $name) {
        expect(str_convert_encoding("\x00\x00\x00\x41", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding("\x00\x00\xFE\xFF\x00\x00\x00\x41", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding("\xFF\xFE\x00\x00\x41\x00\x00\x00", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding('A', 'UTF-8', $name))->toBe("\x00\x00\xFE\xFF\x00\x00\x00\x41")
            ->and(str_convert_encoding("\x00\x00\xFE\xFF", $name, 'UTF-8'))->toBe('')
            ->and(str_convert_encoding('', 'UTF-8', $name))->toBe("\x00\x00\xFE\xFF");
    }

    foreach (['UCS-2', 'ucs2', 'ISO-10646-UCS-2', 'UNICODE'] as $name) {
        expect(str_convert_encoding("\x00\x41", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding("\xFF\xFE\x41\x00", $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding('A', 'UTF-8', $name))->toBe("\xFE\xFF\x00\x41")
            ->and(fn() => str_convert_encoding('😀', 'UTF-8', $name))->toThrow(InvalidArgumentException::class);
    }
});

it('consumes only a transport BOM and preserves literal BOM code points in explicit encodings', function (): void {
    $value = "\u{FEFF}A\u{FEFF}\u{FFFE}";
    foreach (['UTF-16', 'UTF-32', 'UCS-2', 'UCS-4'] as $name) {
        expect(str_convert_encoding(str_convert_encoding($value, 'UTF-8', $name), $name, 'UTF-8'))->toBe($value);
    }

    expect(str_convert_encoding("\xFE\xFF\x00\x41", 'UTF-16BE', 'UTF-8'))->toBe("\u{FEFF}A")
        ->and(str_convert_encoding("\xFF\xFE\x41\x00", 'UTF-16LE', 'UTF-8'))->toBe("\u{FEFF}A")
        ->and(str_convert_encoding("\x00\x00\xFE\xFF", 'UTF-32BE', 'UTF-8'))->toBe("\u{FEFF}")
        ->and(str_convert_encoding("\xFF\xFE\x00\x00", 'UTF-32LE', 'UTF-8'))->toBe("\u{FEFF}")
        ->and(str_convert_encoding("\u{FEFF}", 'UTF-8', 'UTF-16BE'))->toBe("\xFE\xFF");
});

it('validates UTF-16 and UTF-32 payloads in the byte order identified by the BOM', function (): void {
    foreach ([
        ["\xFE\xFF\xD8\x00", 'UTF-16'],
        ["\xFF\xFE\x00\xD8", 'UTF-16'],
        ["\x00\x00\xFE\xFF\x00\x11\x00\x00", 'UTF-32'],
        ["\xFF\xFE\x00\x00\x00\x00\x11\x00", 'UTF-32'],
        ["\x00\x11\x00\x00", 'UCS-4BE'],
        ["\x00\x00\x11\x00", 'UCS-4LE'],
        ["\xFE\xFF\x00", 'UTF-16'],
        ["\x00\x00\xFE", 'UTF-32'],
    ] as [$value, $encoding]) {
        expect(fn() => str_convert_encoding($value, $encoding, 'UTF-8'))->toThrow(InvalidArgumentException::class);
    }
});

it('supports explicit legacy byte-order aliases without accepting non-scalar UCS-4 data', function (): void {
    foreach ([
        ['byte2be', "\x00\x41"],
        ['byte2le', "\x41\x00"],
        ['byte4be', "\x00\x00\x00\x41"],
        ['byte4le', "\x41\x00\x00\x00"],
        ['UCS-4BE', "\x00\x00\x00\x41"],
        ['UCS-4LE', "\x41\x00\x00\x00"],
    ] as [$name, $value]) {
        expect(str_convert_encoding($value, $name, 'UTF-8'))->toBe('A')
            ->and(str_convert_encoding('A', 'UTF-8', $name))->toBe($value);
    }
});

it('rejects non-reversible legacy character mappings even when iconv reports success', function (): void {
    // These mappings are not necessarily identical across libc/libiconv
    // versions. Compare against the actual platform decoder; on glibc the
    // yen, wave dash and minus sign cases are real successful-but-lossy
    // conversions, not unsupported encoding errors.
    $cases = [
        ['¥', 'CP932'],
        ['¥', 'EUC-JP'],
        ['\\', 'SHIFT_JIS'],
        ['~', 'SHIFT_JIS'],
        ['〜', 'CP932'],
        ['−', 'CP932'],
        ['日本語', 'CP932'],
        ['日本語', 'EUC-JP'],
        ['日本語', 'ISO-2022-JP'],
    ];

    $convert = static function (string $value, string $from, string $to): string|false {
        $failed = false;
        set_error_handler(static function () use (&$failed): bool {
            $failed = true;

            return true;
        }, E_NOTICE | E_WARNING);
        try {
            $result = iconv($from, $to, $value);

            return $failed ? false : $result;
        } finally {
            restore_error_handler();
        }
    };

    foreach ($cases as [$value, $encoding]) {
        $encoded = $convert($value, 'UTF-8', $encoding);
        if ($encoded === false || $convert($encoded, $encoding, 'UTF-8') !== $value
            || !mb_check_encoding($encoded, $encoding)) {
            try {
                str_convert_encoding($value, 'UTF-8', $encoding);
                throw new LogicException('Expected an unsupported or lossy conversion to fail.');
            } catch (InvalidArgumentException|RuntimeException $exception) {
                expect($exception->getMessage())->not->toBe('');
            }
            continue;
        }

        expect(str_convert_encoding($value, 'UTF-8', $encoding))->toBe($encoded)
            ->and(str_convert_encoding($encoded, $encoding, 'UTF-8'))->toBe($value);
    }
});

it('preserves the source Unicode sequence across legacy-to-legacy conversions', function (): void {
    // ISO-8859-1 0xA5 is U+00A5, not a backslash. On glibc CP932 can
    // encode U+00A5 but cannot decode it back to the same character.
    $encoded = str_convert_encoding("\xA5", 'ISO-8859-1', 'UTF-8');
    expect($encoded)->toBe('¥')
        ->and(str_convert_encoding("\xE9", 'ISO-8859-1', 'UTF-16BE'))->toBe("\x00\xE9")
        ->and(str_convert_encoding("\x00\xE9", 'UTF-16BE', 'ISO-8859-1'))->toBe("\xE9");

    if (ICONV_IMPL === 'glibc') {
        expect(iconv('UTF-8', 'CP932', '¥'))->toBe('\\')
            ->and(iconv('CP932', 'UTF-8', '\\'))->toBe('\\')
            ->and(fn() => str_convert_encoding("\xA5", 'ISO-8859-1', 'CP932'))
            ->toThrow(InvalidArgumentException::class, 'Conversion would change Unicode characters.');
    }
});

it('rejects surrogate UCS-2 data even in identity conversions', function (): void {
    foreach ([
        ["\xD8\x00", 'UCS-2BE'],
        ["\x00\xD8", 'UCS-2LE'],
        ["\xFE\xFF\xD8\x00", 'UCS-2'],
    ] as [$value, $encoding]) {
        expect(fn() => str_convert_encoding($value, $encoding, $encoding))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_convert_encoding($value, $encoding, 'UTF-8'))->toThrow(InvalidArgumentException::class);
    }
});

it('preserves arbitrary valid UTF-8 bytes when using the UTF8 alias', function (): void {
    $value = "\0\u{FEFF}e\u{0301}👩🏽‍💻\u{10FFFF}";
    expect(str_convert_encoding($value, 'UTF8', 'utf-8'))->toBe($value)
        ->and(str_convert_encoding($value, 'UTF-8', 'utf8'))->toBe($value)
        ->and(fn() => str_convert_encoding("\xFF", 'UTF8', 'UTF8'))->toThrow(InvalidArgumentException::class);
});

it('enforces the UCS-2 scalar repertoire independently of the native converter', function (): void {
    // All BMP scalars, including noncharacters, remain representable.
    $bmp = "\0\u{D7FF}\u{E000}\u{FFFF}";
    foreach (['UCS-2BE', 'ucs-2be', 'byte2be', 'UCS-2LE', 'ucs-2le', 'byte2le'] as $encoding) {
        $order = str_ends_with(strtolower($encoding), 'be') ? 'UTF-16BE' : 'UTF-16LE';
        $expected = mb_convert_encoding($bmp, $order, 'UTF-8');
        expect(str_convert_encoding($bmp, 'UTF-8', $encoding))->toBe($expected)
            ->and(str_convert_encoding($expected, $encoding, 'UTF-8'))->toBe($bmp);

        foreach (["\u{10000}", "\u{40000}", "\u{80000}", "\u{C0000}", "\u{10FFFF}", 'A😀B'] as $supplementary) {
            $pair = mb_convert_encoding($supplementary, $order, 'UTF-8');
            expect(fn() => str_convert_encoding($supplementary, 'UTF-8', $encoding))
                ->toThrow(InvalidArgumentException::class, 'UCS-2 cannot represent supplementary Unicode characters.')
                ->and(fn() => str_convert_encoding($pair, $encoding, 'UTF-8'))
                ->toThrow(InvalidArgumentException::class, 'UCS-2 cannot represent supplementary Unicode characters.')
                ->and(fn() => str_convert_encoding($pair, $encoding, $encoding))
                ->toThrow(InvalidArgumentException::class, 'UCS-2 cannot represent supplementary Unicode characters.');
        }
    }

    foreach (['UCS-2', 'ucs2', 'ISO-10646-UCS-2', 'UNICODE'] as $encoding) {
        expect(fn() => str_convert_encoding("\xD8\x3D\xDE\x00", $encoding, 'UTF-8'))
            ->toThrow(InvalidArgumentException::class, 'UCS-2 cannot represent supplementary Unicode characters.')
            ->and(fn() => str_convert_encoding("\xFF\xFE\x3D\xD8\x00\xDE", $encoding, 'UTF-8'))
            ->toThrow(InvalidArgumentException::class, 'UCS-2 cannot represent supplementary Unicode characters.');
    }
});

it('extracts using long delimiters with false anchors and preserves overlapping last matches', function (): void {
    $delimiter = str_repeat('a', 64) . 'b' . str_repeat('a', 64);
    $prefix = str_repeat('a', 200) . 'x';
    $suffix = 'z' . str_repeat('a', 200);
    $value = $prefix . $delimiter . 'payload' . $delimiter . $suffix;

    expect(str_before($value, $delimiter))->toBe($prefix)
        ->and(str_before($value, $delimiter, last: true))->toBe($prefix . $delimiter . 'payload')
        ->and(str_after($value, $delimiter))->toBe('payload' . $delimiter . $suffix)
        ->and(str_after($value, $delimiter, last: true))->toBe($suffix)
        ->and(str_between($value, $delimiter, $delimiter))->toBe('payload')
        ->and(str_between($prefix . $delimiter . $suffix, $delimiter, $delimiter))->toBeNull()
        ->and(str_before($prefix, $delimiter))->toBeNull()
        ->and(str_after($suffix, $delimiter, last: true))->toBeNull()
        ->and(str_before(str_repeat('a', 70), str_repeat('a', 65), last: true))->toBe('aaaaa');
});

it('rejects transfer encodings and their aliases without native deprecations', function (): void {
    $handler = static function (int $severity, string $message): never {
        throw new LogicException('Unexpected native diagnostic: ' . $message);
    };
    set_error_handler($handler);

    try {
        foreach (['BASE64', 'base64', 'Quoted-Printable', 'qprint', 'HTML-ENTITIES', 'html', 'UUENCODE', 'x-uuencode'] as $name) {
            foreach (['', 'QQ==', 'ordinary text'] as $value) {
                expect(fn() => str_convert_encoding($value, $name, 'UTF-8'))
                    ->toThrow(InvalidArgumentException::class, 'Transfer encodings are not character encodings.')
                    ->and(fn() => str_convert_encoding($value, 'UTF-8', $name))
                    ->toThrow(InvalidArgumentException::class, 'Transfer encodings are not character encodings.')
                    ->and(get_error_handler())->toBe($handler);
            }
        }

        expect(str_convert_encoding('é', 'UTF-8', 'ISO-8859-1'))->toBe("\xE9")
            ->and(get_error_handler())->toBe($handler);
    } finally {
        restore_error_handler();
    }
});
