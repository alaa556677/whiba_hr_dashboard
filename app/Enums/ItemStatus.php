<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ItemStatus: string implements HasColor, HasLabel
{
    use Concerns;

    case Active = 'active';
    case Cancelled = 'cancelled';

    public static function translationKey(): string
    {
        return 'item_status';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Cancelled => 'gray',
        };
    }
}
