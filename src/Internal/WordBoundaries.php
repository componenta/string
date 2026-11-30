<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use Generator;
use IntlBreakIterator;
use IntlRuleBasedBreakIterator;
use RuntimeException;

/** @internal */
final class WordBoundaries
{
    private function __construct() {}

    /** @return Generator<int, array{int, int}, mixed, void> UTF-8 byte ranges [start, end). */
    public static function iterate(string $value, string $locale): Generator
    {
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
