<?php

declare(strict_types=1);

namespace Componenta\String;

enum LengthUnit
{
    case Byte;
    case CodePoint;
    case Grapheme;
}
