<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PayslipItemKind: string implements HasColor, HasLabel
{
    use Concerns;

    case Earning = 'earning';
    case Deduction = 'deduction';

    public static function translationKey(): string
    {
        return 'payslip_item_kind';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Earning => 'success',
            self::Deduction => 'danger',
        };
    }
}
