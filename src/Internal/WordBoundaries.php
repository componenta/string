<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Generator;
use IntlBreakIterator;
use IntlException;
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
        $length = strlen($locale);
        if ($length === 0 || $length > INTL_MAX_LOCALE_LEN
            || strspn($locale, '!"#$%&\'()*+,-./0123456789:;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\\]^_`abcdefghijklmnopqrstuvwxyz{|}~') !== $length) {
            throw new InvalidArgumentException('Locale must be a nonempty printable ASCII identifier within the ICU length limit.');
        }

        try {
            $iterator = IntlBreakIterator::createWordInstance($locale);

            if (!$iterator instanceof IntlRuleBasedBreakIterator || !$iterator->setText($value)) {
                throw new RuntimeException('Unable to initialize word segmentation.');
            }
        } catch (IntlException $exception) {
            throw new RuntimeException('Unable to initialize word segmentation.', previous: $exception);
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
