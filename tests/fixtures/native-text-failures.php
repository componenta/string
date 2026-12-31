<?php

declare(strict_types=1);

use function Componenta\String\str_before;
use function Componenta\String\str_chunks;
use function Componenta\String\str_convert_encoding;
use function Componenta\String\str_length;
use function Componenta\String\str_slice;

// This process alone replaces the four native entry points. Keep UTF-8
// validation, round-trip checks and all Componenta code real.
if (!function_exists('grapheme_strlen') && !function_exists('iconv')) {
    function grapheme_strlen(string $string): int|false|null
    {
        return null;
    }

    function grapheme_substr(string $string, int $offset, ?int $length = null, ?string $locale = null): string|false
    {
        return false;
    }

    function grapheme_str_split(string $string, int $length = 1, ?string $locale = null): array|false
    {
        return false;
    }

    function iconv(string $from, string $to, string $string): string|false
    {
        return match ($string) {
            'refused' => false,
            'warning' => (static function (): string {
                // A real E_WARNING exercises the converter's diagnostic handling.
                fopen(__FILE__ . '/not-a-directory', 'rb');
                return 'warning';
            })(),
            'decoded' => "\xff", // Invalid UTF-8.
            'encoded' => "\x00", // Incomplete UTF-16BE unit.
            default => throw new LogicException('Unexpected conversion input.'),
        };
    }
} else {
    throw new LogicException('Run this fixture with the native functions disabled.');
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$examples = [
    'length' => static fn() => str_length('é'),
    'slice' => static fn() => str_slice('éé', 1, 1),
    'chunks' => static fn() => str_chunks('éé', 1),
    'conversion refused' => static fn() => str_convert_encoding('refused', 'UTF-8', 'ASCII'),
    'diagnostic with output' => static fn() => str_convert_encoding('warning', 'UTF-8', 'ASCII'),
    'invalid decoded text' => static fn() => str_convert_encoding('decoded', 'ISO-8859-1', 'UTF-8'),
    'invalid target bytes' => static fn() => str_convert_encoding('encoded', 'UTF-8', 'UTF-16BE'),
];
$handler = static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
};
$results = ['byte prefix' => str_before('é:one', ':')];
set_error_handler($handler);
try {
    foreach ($examples as $name => $example) {
        try {
            $example();
            throw new LogicException("Expected failure for $name.");
        } catch (RuntimeException|InvalidArgumentException $exception) {
            $results[$name] = $exception::class;
        }
        if (get_error_handler() !== $handler) {
            throw new LogicException("Lost error handler after $name.");
        }
    }
} finally {
    restore_error_handler();
}
echo json_encode($results, JSON_THROW_ON_ERROR);
