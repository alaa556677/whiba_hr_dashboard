<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InstallmentStatus: string implements HasColor, HasLabel
{
    use Concerns;

    case Paid = 'paid';
    case Current = 'current';
    case Upcoming = 'upcoming';

    public static function translationKey(): string
    {
        return 'installment_status';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Current => 'warning',
            self::Upcoming => 'gray',
        };
    }
}
