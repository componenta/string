<?php

declare(strict_types=1);

use Componenta\String\Tools\UnicodeFixture;

require_once dirname(__DIR__) . '/tools/UnicodeFixture.php';

it('reads complete fixtures and rejects incomplete or malformed files', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'unicode-fixture-');
    if ($file === false) {
        throw new RuntimeException('Unable to create fixture.');
    }

    $header = 'GraphemeBreakTest-17.0.0.txt';
    try {
        file_put_contents($file, "# $header\r\n# Comment\r\n÷ 0061 ÷\r\n# Lines: 1\r\n# EOF\r\n\r\n");
        expect(iterator_to_array(UnicodeFixture::rows($file, $header, requireCount: true)))
            ->toBe([3 => [null, '÷ 0061 ÷']]);

        foreach ([
            "# $header\n÷ 0061 ÷\n# Lines: 1\n",
            "# $header\n÷ 0061 ÷\n# EOF\n",
            "# $header\n÷ 0061 ÷\n# Lines: 2\n# EOF\n",
            "# $header\n# Lines: 0\n# EOF\n",
            "# $header\n÷ 0061 ÷\n# Lines: 1\n# EOF\n÷ 0062 ÷\n",
            "# $header\n÷ 0061 ÷\n# Lines: 1\n÷ 0062 ÷\n# EOF\n",
            "# $header\n÷ 0061 ÷\n# Lines: 1\n# Lines: 1\n# EOF\n",
            "# $header.bak\n÷ 0061 ÷\n# Lines: 1\n# EOF\n",
        ] as $invalid) {
            file_put_contents($file, $invalid);
            expect(fn() => iterator_to_array(UnicodeFixture::rows($file, $header, requireCount: true)))
                ->toThrow(RuntimeException::class);
        }
    } finally {
        unlink($file);
    }
});

it('preserves normalization sections and rejects missing required sections or malformed rows', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'unicode-fixture-');
    if ($file === false) {
        throw new RuntimeException('Unable to create fixture.');
    }

    $header = "# NormalizationTest-17.0.0.txt\n";
    $row = "0041;0041;0041;0041;0041;\n";
    $complete = $header . "@Part0\n" . $row . "@Part1\n" . $row . "@Part2\n" . $row . "@Part3\n" . $row . "# EOF\n";

    try {
        file_put_contents($file, $complete);
        expect(array_values(iterator_to_array(UnicodeFixture::normalizationRows($file, '17.0.0'))))
            ->toBe(array_map(static fn(int $part): array => [$part, ['A', 'A', 'A', 'A', 'A']], range(0, 3)));

        foreach ([
            $header . $row . "# EOF\n",
            str_replace("@Part3\n" . $row, '', $complete),
            str_replace('@Part2', '@Part1', $complete),
            str_replace('@Part2', '@unknown', $complete),
            str_replace('0041;', 'D800;', $complete),
            str_replace('0041;', '110000;', $complete),
            str_replace('0041;', '0041 0042;', $complete),
            str_replace("0041;\n", "0041;0042;\n", $complete),
        ] as $invalid) {
            file_put_contents($file, $invalid);
            expect(fn() => iterator_to_array(UnicodeFixture::normalizationRows($file, '17.0.0')))
                ->toThrow(RuntimeException::class);
        }
    } finally {
        unlink($file);
    }
});

it('parses exact alternating scalar and grapheme boundary tokens', function (): void {
    expect(UnicodeFixture::graphemes('÷ 0061 × 0301 ÷ 0062 ÷'))
        ->toBe([["a\u{0301}", 'b'], ['a', "\u{0301}", 'b']])
        ->and(UnicodeFixture::graphemes('÷ 0000 ÷ 10FFFF ÷'))
        ->toBe([["\0", "\u{10FFFF}"], ["\0", "\u{10FFFF}"]]);

    foreach ([
        '÷ 0061 0062 ÷', '÷ 0061 0062 0063 ÷', '÷ ÷ 0061 ÷', '÷ × ÷',
        '× 0061 ÷', '÷ 0061 ×', '÷ DFFF ÷', '÷ 110000 ÷', '÷ 00000000 ÷',
    ] as $invalid) {
        expect(fn() => UnicodeFixture::graphemes($invalid))->toThrow(RuntimeException::class);
    }
});
