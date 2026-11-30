<?php

declare(strict_types=1);

namespace Componenta\String;

use Componenta\String\Internal\Unicode;
use InvalidArgumentException;
use IntlException;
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

        Unicode::requireValid($id);
        if (str_contains($id, "\0")) {
            throw new InvalidArgumentException('Transform identifier must not contain NUL.');
        }

        try {
            $this->transliterator = Transliterator::create($id)
                ?? throw new InvalidArgumentException('Invalid ICU transform identifier.');
        } catch (IntlException $exception) {
            throw new InvalidArgumentException('Invalid ICU transform identifier.', previous: $exception);
        }
    }

    public function transliterate(string $value): string
    {
        Unicode::requireValid($value);
        try {
            $result = $this->transliterator->transliterate($value);
        } catch (IntlException $exception) {
            throw new RuntimeException('ICU transliteration failed.', previous: $exception);
        }

        if ($result === false) {
            throw new RuntimeException('ICU transliteration failed.');
        }

        return $result;
    }
}
