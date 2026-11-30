<?php

declare(strict_types=1);

namespace Componenta\String\Benchmarks;

use PhpBench\Attributes as Bench;
use function Componenta\String\str_convert_encoding;
use Componenta\String\LengthUnit;
use function Componenta\String\str_before;
use function Componenta\String\str_position;
use function Componenta\String\str_snake;
use function Componenta\String\str_truncate;

#[Bench\BeforeMethods('prepare')]
#[Bench\Revs(10)]
#[Bench\Iterations(5)]
final class LargeStringBench
{
    private string $ascii;
    private string $regional;
    private string $combining;
    private string $longRepeated;
    private string $longNeedle;
    private string $repeatedAscii;
    private string $missingLongNeedle;
    private string $missingLongPrefix;
    private string $falseComplementaryAnchors;

    public function prepare(): void
    {
        $this->ascii = str_repeat('abcdefghij', 10000) . 'needle';
        $this->regional = str_repeat('🇸🇪', 10000) . '🇸';
        $this->combining = str_repeat("a\u{0301}", 10000) . 'a';
        $this->longRepeated = str_repeat("a\u{0301}", 32000);
        $this->longNeedle = str_repeat("a\u{0301}", 16000) . 'a';
        $this->repeatedAscii = str_repeat('a', 64000);
        $this->missingLongNeedle = str_repeat('a', 32000) . 'b';
        $this->missingLongPrefix = 'b' . str_repeat('a', 32000);
        $this->falseComplementaryAnchors = str_repeat('a', 16000) . 'b' . str_repeat('a', 16000);
    }

    public function benchAsciiLateMatch(): void
    {
        str_position($this->ascii, 'needle');
    }

    public function benchUnicodeNoMatch(): void
    {
        str_position($this->combining, 'needle');
    }

    public function benchRegionalPartialMatches(): void
    {
        str_position($this->regional, '🇸');
    }

    public function benchCombiningPartialMatches(): void
    {
        str_position($this->combining, 'a');
    }

    public function benchUtf8ToUtf16(): void
    {
        str_convert_encoding($this->regional, 'UTF-8', 'UTF-16LE');
    }

    public function benchUtf8Identity(): void
    {
        str_convert_encoding($this->regional, 'UTF-8', 'UTF-8');
    }

    public function benchLongNeedlePartialMatches(): void
    {
        str_position($this->longRepeated, $this->longNeedle);
    }

    public function benchLongMissingByteNeedle(): void
    {
        str_position($this->repeatedAscii, $this->missingLongNeedle, unit: LengthUnit::Byte);
    }

    public function benchLongMissingLastDelimiter(): void
    {
        str_before($this->repeatedAscii, $this->missingLongNeedle, last: true);
    }

    public function benchLongMissingLastPrefix(): void
    {
        str_before($this->repeatedAscii, $this->missingLongPrefix, last: true);
    }

    public function benchLongFalseComplementaryAnchors(): void
    {
        str_position($this->repeatedAscii, $this->falseComplementaryAnchors, unit: LengthUnit::Byte);
    }

    public function benchTruncateLarge(): void
    {
        str_truncate($this->combining, 20);
    }

    public function benchLongCombiningName(): void
    {
        str_snake('a' . str_repeat("\u{0350}", 10000) . 'B');
    }
}
