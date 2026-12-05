<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum NotificationCategory: string implements HasLabel
{
    use Concerns;

    case Requests = 'requests';
    case Pay = 'pay';
    case Attendance = 'attendance';
    case Leaves = 'leaves';
    case General = 'general';

    public static function translationKey(): string
    {
        return 'notification_category';
    }
}
