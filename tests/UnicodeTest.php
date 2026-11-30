<?php

declare(strict_types=1);

use Componenta\String\ComparisonMode;
use Componenta\String\NormalizationForm;
use function Componenta\String\str_casefold;
use function Componenta\String\str_equals;
use function Componenta\String\str_normalize;

it('normalizes canonical and compatibility forms explicitly', function (): void {
    expect(str_normalize("e\u{0301}"))->toBe('é')
        ->and(str_normalize('é', NormalizationForm::NFD))->toBe("e\u{0301}")
        ->and(str_normalize('①ﬁ', NormalizationForm::NFKC))->toBe('1fi')
        ->and(str_normalize('①é', NormalizationForm::NFKD))->toBe("1e\u{0301}")
        ->and(str_normalize('①', NormalizationForm::NFC))->toBe('①')
        ->and(str_normalize(''))->toBe('');

    foreach (NormalizationForm::cases() as $form) {
        $normalized = str_normalize("①e\u{0301}Å", $form);
        expect(str_normalize($normalized, $form))->toBe($normalized);
    }
});

it('keeps exact, ASCII, Unicode and canonical comparisons distinct', function (): void {
    expect(str_equals('01', '1'))->toBeFalse()
        ->and(str_equals("\xFF", "\xFF"))->toBeTrue()
        ->and(str_equals("A\xFF\0", "a\xFF\0", ComparisonMode::AsciiCaseless))->toBeTrue()
        ->and(str_equals('É', 'é', ComparisonMode::AsciiCaseless))->toBeFalse()
        ->and(str_equals('Straße', 'STRASSE', ComparisonMode::UnicodeCaseless))->toBeTrue()
        ->and(str_equals('Σ', 'ς', ComparisonMode::UnicodeCaseless))->toBeTrue()
        ->and(str_equals('é', "e\u{0301}", ComparisonMode::UnicodeCaseless))->toBeFalse()
        ->and(str_equals('é', "e\u{0301}", ComparisonMode::Canonical))->toBeTrue()
        ->and(str_equals('É', "e\u{0301}", ComparisonMode::Canonical))->toBeFalse()
        ->and(str_equals('É', "e\u{0301}", ComparisonMode::CanonicalCaseless))->toBeTrue()
        ->and(str_equals('①', '1', ComparisonMode::CanonicalCaseless))->toBeFalse();
});

it('applies full case folding without locale-specific Turkish tailoring', function (): void {
    expect(str_casefold('Straße'))->toBe('strasse')
        ->and(str_casefold("Iİı"))->toBe("ii\u{0307}ı")
        ->and(str_equals('I', 'ı', ComparisonMode::UnicodeCaseless))->toBeFalse();
});

it('normalizes before folding the combining Greek ypogegrammeni', function (): void {
    // The ordering of these marks matters when one folds into a starter.
    $a = "\u{03B1}\u{0345}\u{0301}";
    $b = "\u{03B1}\u{0301}\u{0345}";
    expect(str_equals($a, $b, ComparisonMode::CanonicalCaseless))->toBeTrue();
});

it('rejects malformed UTF-8 for Unicode transformations even on equal inputs', function (): void {
    $invalid = "\xFF";
    expect(fn() => str_normalize($invalid))->toThrow(InvalidArgumentException::class)
        ->and(fn() => str_casefold($invalid))->toThrow(InvalidArgumentException::class);

    foreach ([ComparisonMode::UnicodeCaseless, ComparisonMode::Canonical, ComparisonMode::CanonicalCaseless] as $mode) {
        expect(fn() => str_equals($invalid, $invalid, $mode))->toThrow(InvalidArgumentException::class)
            ->and(fn() => str_equals('a', $invalid, $mode))->toThrow(InvalidArgumentException::class);
    }
});

it('does not depend on mbstring internal encoding or change it', function (): void {
    $old = mb_internal_encoding();
    try {
        mb_internal_encoding('ISO-8859-1');
        expect(str_casefold('É'))->toBe('é')
            ->and(str_equals('Straße', 'STRASSE', ComparisonMode::UnicodeCaseless))->toBeTrue()
            ->and(mb_internal_encoding())->toBe('ISO-8859-1');
    } finally {
        mb_internal_encoding($old);
    }
});

it('rejects invalid UTF-8 in the left operand even when the right operand is valid', function (): void {
    foreach ([ComparisonMode::UnicodeCaseless, ComparisonMode::Canonical, ComparisonMode::CanonicalCaseless] as $mode) {
        expect(fn() => str_equals("\xFF", 'a', $mode))->toThrow(InvalidArgumentException::class, 'Expected valid UTF-8.');
    }
});
