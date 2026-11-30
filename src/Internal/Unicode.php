<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Componenta\String\NormalizationForm;
use InvalidArgumentException;
use IntlBreakIterator;
use IntlException;
use Normalizer;
use RuntimeException;

/** @internal */
final class Unicode
{
    private function __construct() {}

    public static function requireValid(string $value): void
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('Expected valid UTF-8.');
        }
    }

    /** @param non-empty-string $pattern */
    public static function replace(string $pattern, string $replacement, string $value): string
    {
        return preg_replace($pattern, $replacement, $value)
            ?? throw new RuntimeException('Unicode pattern failed: ' . preg_last_error_msg());
    }

    public static function normalize(string $value, NormalizationForm $form): string
    {
        try {
            $result = Normalizer::normalize($value, match ($form) {
                NormalizationForm::NFC => Normalizer::FORM_C,
                NormalizationForm::NFD => Normalizer::FORM_D,
                NormalizationForm::NFKC => Normalizer::FORM_KC,
                NormalizationForm::NFKD => Normalizer::FORM_KD,
            });
        } catch (IntlException $exception) {
            throw new RuntimeException('Unicode normalization failed.', previous: $exception);
        }

        if (!is_string($result)) {
            throw new RuntimeException('Unicode normalization failed.');
        }

        return $result;
    }

    public static function fold(string $value): string
    {
        return mb_convert_case($value, MB_CASE_FOLD, 'UTF-8');
    }

    public static function canonicalFold(string $value): string
    {
        // Unicode D145: NFD(toCasefold(NFD(X))).
        return self::normalize(self::fold(self::normalize($value, NormalizationForm::NFD)), NormalizationForm::NFD);
    }

    public static function characters(string $value): IntlBreakIterator
    {
        try {
            $iterator = IntlBreakIterator::createCharacterInstance('root');

            if ($iterator === null || !$iterator->setText($value)) {
                throw new RuntimeException('Unable to initialize grapheme segmentation.');
            }
        } catch (IntlException $exception) {
            throw new RuntimeException('Unable to initialize grapheme segmentation.', previous: $exception);
        }

        return $iterator;
    }
}
