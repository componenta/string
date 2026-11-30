<?php

declare(strict_types=1);

namespace Componenta\String;

interface TransliteratorInterface
{
    /** Transliterates valid UTF-8 to valid UTF-8. The result is not necessarily ASCII. */
    public function transliterate(string $value): string;
}
