<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Whether a work schedule (دوام) is a morning or an evening one.
 */
enum ShiftPeriod: string implements HasLabel
{
    use Concerns;

    case Morning = 'morning';
    case Evening = 'evening';

    public static function translationKey(): string
    {
        return 'shift_period';
    }

    /**
     * Morning when the work starts before noon.
     */
    public static function fromStartTime(?string $time): self
    {
        return $time !== null && (int) substr($time, 0, 2) >= 12 ? self::Evening : self::Morning;
    }
}
