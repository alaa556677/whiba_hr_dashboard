<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AttendanceStatus: string implements HasColor, HasLabel
{
    use Concerns;

    case Regular = 'regular';
    case Late = 'late';
    case Absent = 'absent';
    case OnLeave = 'on_leave';
    case Holiday = 'holiday';
    case Mission = 'mission';
    case Weekend = 'weekend';
    case NoRecord = 'no_record';

    public static function translationKey(): string
    {
        return 'attendance_status';
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Regular => 'success',
            self::Late => 'warning',
            self::Absent => 'danger',
            self::OnLeave => 'info',
            self::Holiday => 'gray',
            self::Mission => 'info',
            self::Weekend => 'gray',
            self::NoRecord => 'gray',
        };
    }
}
