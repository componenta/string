<?php

declare(strict_types=1);

namespace Componenta\String\Benchmarks;

use Componenta\String\ComparisonMode;
use Componenta\String\LengthUnit;
use LogicException;
use function Componenta\String\str_equals;
use function Componenta\String\str_length;
use function Componenta\String\str_position;
use function Componenta\String\str_snake;
use function Componenta\String\str_truncate;
use PhpBench\Attributes as Bench;

#[Bench\Revs(1000)]
#[Bench\Iterations(5)]
#[Bench\BeforeMethods('verifyWorkloads')]
final class StringBench
{
    private const TEXT = "Привет e\u{0301} 👨‍👩‍👧‍👦";

    public function verifyWorkloads(): void
    {
        if ($this->benchByteLength() !== 42
            || $this->benchCodePointLength() !== 17
            || $this->benchGraphemeLength() !== 10
            || $this->benchGraphemePosition() !== 9
            || !$this->benchCanonicalCaseless()
            || $this->benchNaming() !== 'xml_http_привет_мир'
            || $this->benchTruncate() !== 'Привет …'
        ) {
            throw new LogicException('Unexpected result for a short string benchmark.');
        }
    }

    public function benchByteLength(): int
    {
        return str_length(self::TEXT, LengthUnit::Byte);
    }

    public function benchCodePointLength(): int
    {
        return str_length(self::TEXT, LengthUnit::CodePoint);
    }

    public function benchGraphemeLength(): int
    {
        return str_length(self::TEXT);
    }

    public function benchGraphemePosition(): ?int
    {
        return str_position(self::TEXT, '👨‍👩‍👧‍👦');
    }

    public function benchCanonicalCaseless(): bool
    {
        return str_equals('ÉCOLE', "e\u{0301}cole", ComparisonMode::CanonicalCaseless);
    }

    public function benchNaming(): string
    {
        return str_snake('XMLHttpПриветМир');
    }

    public function benchTruncate(): string
    {
        return str_truncate(self::TEXT, 8);
    }
}
