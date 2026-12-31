<?php

declare(strict_types=1);

namespace Componenta\String\Internal;

use InvalidArgumentException;
use RuntimeException;
use ValueError;

use function str_starts_with;
use function substr;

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

        // UCS-2 is the BMP scalar subset of UTF-16. Some native iconv
        // implementations treat UCS-2 as UTF-16 and accept surrogate pairs.
        // Resolve its byte order using the same codec, then enforce the
        // narrower character repertoire independently of the platform.
        $sourceUcs2 = self::isUcs2($from);
        $targetUcs2 = self::isUcs2($to);
        if ($sourceUcs2) {
            $from = 'UTF-16' . substr($from, -2);
        }
        if ($targetUcs2) {
            $to = 'UTF-16' . substr($to, -2);
        }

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

        // Use Unicode as the pivot: some iconv implementations accept
        // non-reversible mappings even without //TRANSLIT (e.g. yen to
        // backslash in CP932). Valid target bytes alone cannot detect this.
        $decoded = $from === 'UTF-8' ? $value : self::nativeConvert($value, $from, 'UTF-8');

        if ($from !== 'UTF-8' && !mb_check_encoding($decoded, 'UTF-8')) {
            throw new InvalidArgumentException('Source encoding does not represent valid Unicode scalar values.');
        }

        // In valid UTF-8, F0..F4 are precisely the leading bytes of
        // supplementary scalar values; continuation bytes cannot match.
        if (($sourceUcs2 || $targetUcs2) && strpbrk($decoded, "\xF0\xF1\xF2\xF3\xF4") !== false) {
            throw new InvalidArgumentException('UCS-2 cannot represent supplementary Unicode characters.');
        }

        if ($to === 'UTF-8') {
            return $decoded;
        }

        $result = self::nativeConvert($decoded, 'UTF-8', $to);
        if (!mb_check_encoding($result, $to)) {
            throw new RuntimeException('Converter returned invalid data for the target encoding.');
        }

        // Compare code points, not original bytes: stateful encodings and
        // duplicate legacy mappings can encode the same text differently.
        if (self::nativeConvert($result, $to, 'UTF-8') !== $decoded) {
            throw new InvalidArgumentException('Conversion would change Unicode characters.');
        }

        return $bom . $result;
    }

    private static function nativeConvert(string $value, string $from, string $to): string
    {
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

        return $result;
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
            // mbstring also accepts transfer/escaping formats and emits
            // E_DEPRECATED for them. They are not character encodings.
            'BASE64', 'QUOTED-PRINTABLE', 'QPRINT', 'HTML-ENTITIES', 'HTML',
            'UUENCODE', 'X-UUENCODE' => throw new InvalidArgumentException('Transfer encodings are not character encodings.'),
            'UTF8', 'UTF-8' => 'UTF-8',
            'UTF16', 'UTF-16' => 'UTF-16',
            'UTF32', 'UTF-32', 'UCS4', 'UCS-4', 'ISO-10646-UCS-4' => 'UTF-32',
            'UCS-4BE', 'BYTE4BE' => 'UTF-32BE',
            'UCS-4LE', 'BYTE4LE' => 'UTF-32LE',
            'UCS2', 'UCS-2', 'ISO-10646-UCS-2', 'UNICODE' => 'UCS-2',
            'UCS-2BE', 'BYTE2BE' => 'UCS-2BE',
            'UCS-2LE', 'BYTE2LE' => 'UCS-2LE',
            default => $encoding,
        };
    }

    private static function isUcs2(string $encoding): bool
    {
        return $encoding === 'UCS-2BE' || $encoding === 'UCS-2LE';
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
