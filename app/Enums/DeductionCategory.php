<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DeductionCategory: string implements HasLabel
{
    use Concerns;

    case Penalty = 'penalty';
    case UnpaidLeave = 'unpaid_leave';
    case Manual = 'manual';

    public static function translationKey(): string
    {
        return 'deduction_category';
    }
}
