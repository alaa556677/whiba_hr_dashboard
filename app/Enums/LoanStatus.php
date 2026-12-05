<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LoanStatus: string implements HasColor, HasLabel
{
    use Concerns;

    case Active = 'active';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public static function translationKey(): string
    {
        return 'loan_status';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'warning',
            self::Closed => 'success',
            self::Cancelled => 'gray',
        };
    }
}
