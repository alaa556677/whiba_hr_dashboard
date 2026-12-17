<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CustodyCondition: string implements HasColor, HasLabel
{
    use Concerns;

    case Good = 'good';
    case NeedsMaintenance = 'needs_maintenance';

    public static function translationKey(): string
    {
        return 'custody_condition';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Good => 'success',
            self::NeedsMaintenance => 'warning',
        };
    }
}
