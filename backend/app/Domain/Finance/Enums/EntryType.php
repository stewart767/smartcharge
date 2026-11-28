<?php

namespace App\Domain\Finance\Enums;

enum EntryType: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}
