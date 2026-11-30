<?php

declare(strict_types=1);

namespace Componenta\String;

enum ComparisonMode
{
    case Exact;
    case AsciiCaseless;
    case UnicodeCaseless;
    case Canonical;
    case CanonicalCaseless;
}
