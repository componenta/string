<?php

declare(strict_types=1);

namespace Componenta\String;

use Componenta\String\Internal\Unicode;
use InvalidArgumentException;
use RuntimeException;

use function trim;

final readonly class Slugger implements SluggerInterface
{
    private TransliteratorInterface $transliterator;

    public function __construct(?TransliteratorInterface $transliterator = null, private string $separator = '-')
    {
        if ($separator !== '-' && $separator !== '_') {
            throw new InvalidArgumentException('Slug separator must be "-" or "_".');
        }

        $this->transliterator = $transliterator ?? new IcuTransliterator();
    }

    public function slug(string $value): string
    {
        Unicode::requireValid($value);

        $value = $this->transliterator->transliterate(Unicode::normalize($value, NormalizationForm::NFC));
        if (!str_is_utf8($value)) {
            throw new RuntimeException('Transliterator returned invalid UTF-8.');
        }

        $result = preg_replace('/[^a-z0-9]+/', $this->separator, strtolower($value))
            ?? throw new RuntimeException('Unable to build slug.');

        return trim($result, $this->separator);
    }
}
