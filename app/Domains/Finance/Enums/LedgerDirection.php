<?php

namespace App\Domains\Finance\Enums;

enum LedgerDirection: string
{
    case In = 'in';
    case Out = 'out';
}
