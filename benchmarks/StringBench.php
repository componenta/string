<?php

declare(strict_types=1);

namespace Componenta\String\Benchmarks;

use Componenta\String\ComparisonMode;
use Componenta\String\LengthUnit;
use function Componenta\String\str_equals;
use function Componenta\String\str_length;
use function Componenta\String\str_position;
use function Componenta\String\str_snake;
use function Componenta\String\str_truncate;
use PhpBench\Attributes as Bench;

#[Bench\Revs(1000)]
#[Bench\Iterations(5)]
final class StringBench
{
    private const TEXT = "Привет e\u{0301} 👨‍👩‍👧‍👦";

    public function benchByteLength(): void
    {
        str_length(self::TEXT, LengthUnit::Byte);
    }

    public function benchCodePointLength(): void
    {
        str_length(self::TEXT, LengthUnit::CodePoint);
    }

    public function benchGraphemeLength(): void
    {
        str_length(self::TEXT);
    }

    public function benchGraphemePosition(): void
    {
        str_position(self::TEXT, '👨‍👩‍👧‍👦');
    }

    public function benchCanonicalCaseless(): void
    {
        str_equals('ÉCOLE', "e\u{0301}cole", ComparisonMode::CanonicalCaseless);
    }

    public function benchNaming(): void
    {
        str_snake('XMLHttpПриветМир');
    }

    public function benchTruncate(): void
    {
        str_truncate(self::TEXT, 8);
    }
}
