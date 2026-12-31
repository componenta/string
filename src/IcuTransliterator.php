<?php

declare(strict_types=1);

namespace Componenta\String;

use Closure;
use Componenta\String\Internal\Unicode;
use InvalidArgumentException;
use IntlException;
use RuntimeException;
use Transliterator;

use function str_contains;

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
            $this->transliterator = self::withoutNativeDiagnostics(static fn(): ?Transliterator => Transliterator::create($id))
                ?? throw new InvalidArgumentException('Invalid ICU transform identifier.');
        } catch (IntlException $exception) {
            throw new InvalidArgumentException('Invalid ICU transform identifier.', previous: $exception);
        }
    }

    public function transliterate(string $value): string
    {
        Unicode::requireValid($value);
        try {
            $result = self::withoutNativeDiagnostics(fn(): string|false => $this->transliterator->transliterate($value));
        } catch (IntlException $exception) {
            throw new RuntimeException('ICU transliteration failed.', previous: $exception);
        }

        if ($result === false) {
            throw new RuntimeException('ICU transliteration failed.');
        }

        return $result;
    }

    /**
     * Native intl calls may report a warning before returning a failure or
     * throwing IntlException. Preserve the documented exception type even
     * with a legacy error_level and an application handler that throws.
     * Only synchronous ICU calls, without application callbacks, enter here.
     *
     * @template T
     * @param Closure(): T $operation
     * @return T
     */
    private static function withoutNativeDiagnostics(Closure $operation): mixed
    {
        $errorLevel = (int) ini_get('intl.error_level');
        if ($errorLevel === 0) {
            return $operation();
        }

        set_error_handler(static fn(int $severity, string $message): bool => true, $errorLevel);
        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

}
