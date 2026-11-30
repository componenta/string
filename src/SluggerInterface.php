<?php

declare(strict_types=1);

namespace Componenta\String;

use InvalidArgumentException;
use RuntimeException;

interface SluggerInterface
{
    /**
     * Converts valid UTF-8 to a lower-case ASCII slug.
     * The result consists of letters, digits and an implementation-defined
     * ASCII separator; it may be empty and need not be unique or reversible.
     *
     * @throws InvalidArgumentException for malformed UTF-8
     * @throws RuntimeException for processing failures
     */
    public function slug(string $value): string;
}
