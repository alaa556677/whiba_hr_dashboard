<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PenaltyAction: string implements HasLabel
{
    use Concerns;

    case Warning = 'warning';
    case QuarterDay = 'quarter_day';
    case HalfDay = 'half_day';
    case Day = 'day';
    case TwoDays = 'two_days';
    case ThreeDays = 'three_days';

    public static function translationKey(): string
    {
        return 'penalty_action';
    }

    /**
     * Salary days deducted by this action (a warning deducts nothing).
     */
    public function days(): float
    {
        return match ($this) {
            self::Warning => 0.0,
            self::QuarterDay => 0.25,
            self::HalfDay => 0.5,
            self::Day => 1.0,
            self::TwoDays => 2.0,
            self::ThreeDays => 3.0,
        };
    }
}
