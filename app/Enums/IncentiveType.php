<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum IncentiveType: string implements HasLabel
{
    use Concerns;

    case Incentive = 'incentive';
    case Bonus = 'bonus';
    case Refund = 'refund';

    public static function translationKey(): string
    {
        return 'incentive_type';
    }
}
