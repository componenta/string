<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Generator;
use IntlBreakIterator;
use IntlRuleBasedBreakIterator;
use InvalidArgumentException;
use RuntimeException;

/** @internal */
final class WordBoundaries
{
    private function __construct() {}

    /** @return Generator<int, array{int, int}, mixed, void> UTF-8 byte ranges [start, end). */
    public static function iterate(string $value, string $locale): Generator
    {
        // ICU locale identifiers are printable ASCII. Reject NUL (which C
        // APIs may treat as a terminator), control bytes and oversized input
        // before passing it to intl. Unknown well-formed locales can fall back.
        if ($locale === '' || strlen($locale) > INTL_MAX_LOCALE_LEN
            || preg_match('/[\x00-\x20\x7F-\xFF]/', $locale) !== 0) {
            throw new InvalidArgumentException('Locale must be a nonempty printable ASCII identifier within the ICU length limit.');
        }

        $iterator = IntlBreakIterator::createWordInstance($locale);

        if (!$iterator instanceof IntlRuleBasedBreakIterator || !$iterator->setText($value)) {
            throw new RuntimeException('Unable to initialize word segmentation.');
        }

        $start = $iterator->first();

        while (($end = $iterator->next()) !== IntlBreakIterator::DONE) {
            if ($iterator->getRuleStatus() >= IntlBreakIterator::WORD_NONE_LIMIT) {
                yield [$start, $end];
            }

            $start = $end;
        }
    }
}
