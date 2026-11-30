<?php

declare(strict_types=1);

use Componenta\String\IcuTransliterator;
use Componenta\String\Slugger;
use Componenta\String\SluggerInterface;
use Componenta\String\TransliteratorInterface;
use function Componenta\String\str_camel;
use function Componenta\String\str_kebab;
use function Componenta\String\str_name_words;
use function Componenta\String\str_pascal;
use function Componenta\String\str_snake;

it('converts names with documented acronym and digit boundaries', function (): void {
    expect(str_name_words('XMLHttpRequest2FA'))->toBe(['XML', 'Http', 'Request2', 'FA'])
        ->and(str_snake('XMLHttpRequest2FA'))->toBe('xml_http_request2_fa')
        ->and(str_kebab('XMLHttpRequest2FA'))->toBe('xml-http-request2-fa')
        ->and(str_pascal('XMLHttpRequest2FA'))->toBe('XmlHttpRequest2Fa')
        ->and(str_camel('XMLHttpRequest2FA'))->toBe('xmlHttpRequest2Fa')
        ->and(str_snake('  ПриветМир---École  '))->toBe('привет_мир_école')
        ->and(str_snake("Cafe\u{0301}Name"))->toBe('café_name')
        ->and(str_camel('2FA'))->toBe('2Fa')
        ->and(str_pascal(''))->toBe('')
        ->and(str_camel('___'))->toBe('')
        ->and(str_snake('你好世界'))->toBe('你好世界');
    expect(fn() => str_snake("\xFF"))->toThrow(InvalidArgumentException::class);
});

it('transliterates with explicit ICU transforms', function (): void {
    $transliterator = new IcuTransliterator('Latin-ASCII');
    expect($transliterator)->toBeInstanceOf(TransliteratorInterface::class)
        ->and($transliterator->transliterate('Crème brûlée'))->toBe('Creme brulee')
        ->and($transliterator->transliterate(''))->toBe('');
    expect(fn() => $transliterator->transliterate("\xFF"))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new IcuTransliterator(''))->toThrow(InvalidArgumentException::class);
});

it('produces ASCII slugs without implying uniqueness or reversibility', function (): void {
    $slugger = new Slugger();
    expect($slugger)->toBeInstanceOf(SluggerInterface::class)
        ->and($slugger->slug('  Crème brûlée! 42  '))->toBe('creme-brulee-42')
        ->and($slugger->slug('Hello---World'))->toBe('hello-world')
        ->and($slugger->slug('👋!?'))->toBe('')
        ->and($slugger->slug(''))->toBe('')
        ->and($slugger->slug($slugger->slug('Привет мир')))->toBe($slugger->slug('Привет мир'))
        ->and((new Slugger(separator: '_'))->slug('a b'))->toBe('a_b');
    expect(fn() => new Slugger(separator: '/'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => $slugger->slug("\xFF"))->toThrow(InvalidArgumentException::class);
});

it('allows replaceable transliteration and rejects malformed backend output', function (): void {
    $transliterator = new class implements TransliteratorInterface {
        public function transliterate(string $value): string
        {
            return $value === 'é' ? 'CUSTOM 42' : 'unexpected';
        }
    };
    expect((new Slugger($transliterator))->slug("e\u{0301}"))->toBe('custom-42');

    $broken = new class implements TransliteratorInterface {
        public function transliterate(string $value): string
        {
            return "\xFF";
        }
    };
    expect(fn() => (new Slugger($broken))->slug('a'))->toThrow(RuntimeException::class);
});

it('rejects unknown ICU transformations with and without native intl exceptions', function (): void {
    $old = ini_get('intl.use_exceptions');

    try {
        foreach (['0', '1'] as $setting) {
            ini_set('intl.use_exceptions', $setting);
            expect(fn() => new IcuTransliterator('Componenta-Invalid-Transform-123'))->toThrow(InvalidArgumentException::class);
        }
    } finally {
        ini_set('intl.use_exceptions', (string) $old);
    }
});

it('distinguishes an empty ICU transform from an unrecognized transform', function (): void {
    expect(fn() => new IcuTransliterator(''))
        ->toThrow(InvalidArgumentException::class, 'Transform identifier must not be empty.');
});

it('handles long combining-mark sequences without changing their order', function (): void {
    $marks = str_repeat("\u{0350}", 4096);
    expect(str_name_words('a' . $marks . 'B'))->toBe(['a' . $marks, 'B'])
        ->and(str_name_words('AB' . $marks . 'c'))->toBe(['A', 'B' . $marks . 'c'])
        ->and(str_name_words('a' . $marks . 'b'))->toBe(['a' . $marks . 'b']);
});

it('rejects malformed or NUL-containing ICU transform identifiers before ICU parsing', function (): void {
    expect(fn() => new IcuTransliterator("Latin-ASCII\0Any-Latin"))
        ->toThrow(InvalidArgumentException::class, 'Transform identifier must not contain NUL.')
        ->and(fn() => new IcuTransliterator("\xFF"))
        ->toThrow(InvalidArgumentException::class, 'Expected valid UTF-8.');
});

it('reports a genuine slug processing failure when PCRE refuses a match', function (): void {
    $slugger = new Slugger(new IcuTransliterator('Latin-ASCII'));
    $old = ini_get('pcre.backtrack_limit');
    try {
        ini_set('pcre.backtrack_limit', '0');
        expect(fn() => $slugger->slug('a -- b'))->toThrow(RuntimeException::class, 'Unable to build slug.');
    } finally {
        ini_set('pcre.backtrack_limit', (string) $old);
    }
});

it('keeps transliterator argument and processing errors independent of intl diagnostics and restores handlers', function (): void {
    $oldLevel = ini_get('intl.error_level');
    $oldExceptions = ini_get('intl.use_exceptions');
    // PHP 8.5 deprecates configuring a nonzero intl.error_level. Exercise
    // legacy application configuration without leaking that expected setup
    // deprecation into the test runner or hiding other diagnostics.
    $configure = static function (string $level): void {
        set_error_handler(static function (int $severity, string $message): bool {
            if ($severity === E_DEPRECATED && str_contains($message, 'intl.error_level')) {
                return true;
            }

            throw new LogicException('Unexpected configuration diagnostic: ' . $message);
        });
        try {
            ini_set('intl.error_level', $level);
        } finally {
            restore_error_handler();
        }
    };
    $handler = static function (int $severity, string $message): bool {
        throw new LogicException('Unexpected native diagnostic: ' . $message);
    };

    $configure((string) E_WARNING);
    $reporting = error_reporting(0);
    set_error_handler($handler);

    try {
        expect(ini_get('intl.error_level'))->toBe((string) E_WARNING);
        foreach (['0', '1'] as $setting) {
            ini_set('intl.use_exceptions', $setting);
            expect(fn() => new IcuTransliterator('Componenta-Invalid-Transform-123'))
                ->toThrow(InvalidArgumentException::class, 'Invalid ICU transform identifier.')
                ->and(get_error_handler())->toBe($handler)
                ->and((new IcuTransliterator('Latin-ASCII'))->transliterate('Crème'))->toBe('Creme')
                ->and(get_error_handler())->toBe($handler)
                ->and(ini_get('intl.error_level'))->toBe((string) E_WARNING)
                ->and(ini_get('intl.use_exceptions'))->toBe($setting);

            error_clear_last();
            $decoder = new IcuTransliterator('Hex-Any/Java');
            expect($decoder->transliterate('\u0041'))->toBe('A')
                ->and(get_error_handler())->toBe($handler);
            try {
                $decoder->transliterate('\uD800');
                throw new LogicException('Expected ICU to reject an unpaired surrogate.');
            } catch (RuntimeException $exception) {
                $lastError = error_get_last();
                expect($exception->getMessage())->toBe('ICU transliteration failed.')
                    ->and($lastError)->toBeNull();
            }
            expect(get_error_handler())->toBe($handler)
                ->and($decoder->transliterate('\uD83D\uDE00'))->toBe('😀')
                ->and(ini_get('intl.error_level'))->toBe((string) E_WARNING)
                ->and(ini_get('intl.use_exceptions'))->toBe($setting);
        }
    } finally {
        restore_error_handler();
        error_clear_last();
        error_reporting($reporting);
        $configure((string) $oldLevel);
        ini_set('intl.use_exceptions', (string) $oldExceptions);
    }
});

it('rejects a genuine ICU transformation that produces an unpaired UTF-16 surrogate', function (): void {
    $old = ini_get('intl.use_exceptions');
    try {
        $transliterator = new IcuTransliterator('Hex-Any/Java');
        foreach (['0', '1'] as $setting) {
            ini_set('intl.use_exceptions', $setting);
            expect($transliterator->transliterate('\u0041'))->toBe('A')
                ->and($transliterator->transliterate('\uD83D\uDE00'))->toBe('😀')
                ->and(fn() => $transliterator->transliterate('\uD800'))
                ->toThrow(RuntimeException::class, 'ICU transliteration failed.')
                ->and($transliterator->transliterate('\u0042'))->toBe('B');
        }
    } finally {
        ini_set('intl.use_exceptions', (string) $old);
    }
});
