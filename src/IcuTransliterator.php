<?php

declare(strict_types=1);

namespace Componenta\String;

use Componenta\String\Internal\Unicode;
use InvalidArgumentException;
use RuntimeException;
use Transliterator;

final readonly class IcuTransliterator implements TransliteratorInterface
{
    private Transliterator $transliterator;

    /** ICU transform identifier is trusted configuration, not end-user input. */
    public function __construct(string $id = 'Any-Latin; Latin-ASCII')
    {
        if ($id === '') {
            throw new InvalidArgumentException('Transform identifier must not be empty.');
        }

        $this->transliterator = Transliterator::create($id)
            ?? throw new InvalidArgumentException('Invalid ICU transform identifier.');
    }

    public function transliterate(string $value): string
    {
        Unicode::requireValid($value);
        $result = $this->transliterator->transliterate($value);

        if ($result === false) {
            throw new RuntimeException('ICU transliteration failed.');
        }

        return $result;
    }
}
