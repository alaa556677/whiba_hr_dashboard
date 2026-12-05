<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EmployeeStatus: string implements HasColor, HasLabel
{
    use Concerns;

    case Active = 'active';
    case Suspended = 'suspended';
    case Terminated = 'terminated';

    public static function translationKey(): string
    {
        return 'employee_status';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspended => 'warning',
            self::Terminated => 'danger',
        };
    }
}
