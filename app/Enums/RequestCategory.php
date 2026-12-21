<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The four groups the requests inbox and the app list requests under.
 */
enum RequestCategory: string implements HasLabel
{
    use Concerns;

    case AttendanceLeaves = 'attendance_leaves';
    case Financial = 'financial';
    case Complaints = 'complaints';
    case Documents = 'documents';

    public static function translationKey(): string
    {
        return 'request_category';
    }

    /**
     * @return list<RequestType>
     */
    public function types(): array
    {
        return array_values(array_filter(RequestType::cases(), fn (RequestType $type): bool => $type->category() === $this));
    }

    public function icon(): string
    {
        return match ($this) {
            self::AttendanceLeaves => 'heroicon-o-calendar-days',
            self::Financial => 'heroicon-o-banknotes',
            self::Complaints => 'heroicon-o-scale',
            self::Documents => 'heroicon-o-document-text',
        };
    }
}
