<?php

declare(strict_types=1);

use function Componenta\String\str_before;
use function Componenta\String\str_normalize;
use function Componenta\String\str_position;
use function Componenta\String\str_words;

// Only used by the -n subprocess. Real ICU cannot be made to run out of
// resources reliably. Exercise both failure modes of its native factories.
if (!extension_loaded('intl')) {
    define('INTL_MAX_LOCALE_LEN', 156);

    final class IntlException extends Exception {}

    final class Normalizer
    {
        public const int FORM_C = 16;
        public const int FORM_D = 4;
        public const int FORM_KC = 32;
        public const int FORM_KD = 8;

        public static function normalize(string $value, int $form): string|false
        {
            if ($value === 'throw') {
                throw new IntlException('Normalization failed.');
            }

            return false;
        }
    }

    final class IntlBreakIterator
    {
        public const int DONE = -1;
        public const int WORD_NONE_LIMIT = 100;

        public static bool $throw = false;

        public static function createWordInstance(string $locale): ?self
        {
            if (self::$throw) {
                throw new IntlException('Word iterator failed.');
            }

            return null;
        }

        public static function createCharacterInstance(string $locale): ?self
        {
            if (self::$throw) {
                throw new IntlException('Character iterator failed.');
            }

            return null;
        }
    }
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$results = ['byte prefix' => str_before('é:one', ':')];
foreach ([false, true] as $throw) {
    IntlBreakIterator::$throw = $throw;
    $examples = [
        'normalization' => static fn() => str_normalize($throw ? 'throw' : 'refuse'),
        'word boundaries' => static fn() => str_words('one two', 'en'),
        'grapheme boundaries' => static fn() => str_position('café', 'é'),
    ];
    foreach ($examples as $name => $example) {
        try {
            $example();
            throw new LogicException("Expected failure for $name.");
        } catch (RuntimeException $exception) {
            $previous = $exception->getPrevious();
            $results[$name][] = $previous === null ? null : $previous::class;
        }
    }
}

echo json_encode($results, JSON_THROW_ON_ERROR);
