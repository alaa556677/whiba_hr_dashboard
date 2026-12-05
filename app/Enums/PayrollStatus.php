<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PayrollStatus: string implements HasColor, HasLabel
{
    use Concerns;

    case Draft = 'draft';
    case InPreparation = 'in_preparation';
    case Approved = 'approved';
    case Paid = 'paid';

    public static function translationKey(): string
    {
        return 'payroll_status';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InPreparation => 'warning',
            self::Approved => 'info',
            self::Paid => 'success',
        };
    }

    /**
     * Approved and paid periods are locked: their payslips cannot change.
     */
    public function isLocked(): bool
    {
        return in_array($this, [self::Approved, self::Paid], true);
    }
}
