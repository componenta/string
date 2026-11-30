<?php

declare(strict_types=1);

namespace Componenta\String;

enum NormalizationForm: string
{
    case NFC = 'NFC';
    case NFD = 'NFD';
    case NFKC = 'NFKC';
    case NFKD = 'NFKD';
}
