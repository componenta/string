<?php

declare(strict_types=1);

namespace Componenta\String;

interface SluggerInterface
{
    /** Returns an ASCII slug using lower-case letters, digits and the configured separator. */
    public function slug(string $value): string;
}
