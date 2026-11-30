<?php

declare(strict_types=1);

namespace Componenta\String;

use InvalidArgumentException;
use RuntimeException;

interface TransliteratorInterface
{
    /**
     * Transliterates valid UTF-8 to valid UTF-8 without an ASCII guarantee.
     * The mapping may be lossy and locale- or implementation-dependent.
     *
     * @throws InvalidArgumentException for malformed UTF-8
     * @throws RuntimeException for processing failures
     */
    public function transliterate(string $value): string;
}
