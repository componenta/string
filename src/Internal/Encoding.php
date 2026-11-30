<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use InvalidArgumentException;
use RuntimeException;
use ValueError;

/** @internal */
final class Encoding
{
    private function __construct() {}

    public static function convert(string $value, string $from, string $to): string
    {
        $from = self::name($from);
        $to = self::name($to);
        [$value, $from] = self::decodeBom($value, $from);
        [$to, $bom] = self::target($to);

        // iconv implementations may accept out-of-range Unicode scalars.
        // Validate using the same concrete byte order used for conversion.
        try {
            $validInput = mb_check_encoding($value, $from);
            if (!mb_check_encoding('', $to)) {
                throw new InvalidArgumentException('Unsupported target encoding.');
            }
        } catch (ValueError $exception) {
            throw new InvalidArgumentException('Unsupported encoding.', previous: $exception);
        }

        if (!$validInput) {
            throw new InvalidArgumentException('Input is not valid in the source encoding.');
        }

        // Capture diagnostics only for this synchronous native call. Restore
        // the application handler before returning or reporting an error.
        $diagnostic = false;
        set_error_handler(static function (int $severity, string $message) use (&$diagnostic): bool {
            $diagnostic = true;

            return true;
        }, E_NOTICE | E_WARNING);

        try {
            $result = iconv($from, $to, $value);
        } finally {
            restore_error_handler();
        }

        if ($result === false || $diagnostic) {
            throw new InvalidArgumentException('Invalid input, unsupported encoding, or unrepresentable output.');
        }

        if (!mb_check_encoding($result, $to)) {
            throw new RuntimeException('Converter returned invalid data for the target encoding.');
        }

        return $bom . $result;
    }

    private static function name(string $encoding): string
    {
        $alphanumeric = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

        if (strspn($encoding, $alphanumeric) === 0
            || strspn($encoding, $alphanumeric . '._:-') !== strlen($encoding)) {
            throw new InvalidArgumentException('Encoding names must be explicit, without conversion modifiers.');
        }

        // Only canonicalize aliases with known identical semantics. In
        // particular, MIME names are not reliable canonical names for all
        // legacy encodings (different mappings may share a MIME name).
        return match (strtoupper($encoding)) {
            'UTF16', 'UTF-16' => 'UTF-16',
            'UTF32', 'UTF-32', 'UCS4', 'UCS-4', 'ISO-10646-UCS-4' => 'UTF-32',
            'UCS-4BE', 'BYTE4BE' => 'UTF-32BE',
            'UCS-4LE', 'BYTE4LE' => 'UTF-32LE',
            'UCS2', 'UCS-2', 'ISO-10646-UCS-2', 'UNICODE' => 'UCS-2',
            'BYTE2BE' => 'UCS-2BE',
            'BYTE2LE' => 'UCS-2LE',
            default => $encoding,
        };
    }

    /** @return array{string, string} Payload and explicit source encoding. */
    private static function decodeBom(string $value, string $encoding): array
    {
        if ($encoding === 'UTF-32') {
            if (str_starts_with($value, "\xFF\xFE\x00\x00")) {
                return [substr($value, 4), 'UTF-32LE'];
            }

            return [
                str_starts_with($value, "\x00\x00\xFE\xFF") ? substr($value, 4) : $value,
                'UTF-32BE',
            ];
        }

        if ($encoding === 'UTF-16' || $encoding === 'UCS-2') {
            if (str_starts_with($value, "\xFF\xFE")) {
                return [substr($value, 2), $encoding . 'LE'];
            }

            return [
                str_starts_with($value, "\xFE\xFF") ? substr($value, 2) : $value,
                $encoding . 'BE',
            ];
        }

        return [$value, $encoding];
    }

    /** @return array{string, string} Explicit destination encoding and BOM. */
    private static function target(string $encoding): array
    {
        return match ($encoding) {
            'UTF-32' => ['UTF-32BE', "\x00\x00\xFE\xFF"],
            'UTF-16', 'UCS-2' => [$encoding . 'BE', "\xFE\xFF"],
            default => [$encoding, ''],
        };
    }
}
