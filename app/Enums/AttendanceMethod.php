<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AttendanceMethod: string implements HasLabel
{
    use Concerns;

    case Barcode = 'barcode';
    case Manual = 'manual';
    case Correction = 'correction';

    public static function translationKey(): string
    {
        return 'attendance_method';
    }
}
