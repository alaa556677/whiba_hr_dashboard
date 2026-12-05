<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * API formats (spec 6.1): dates YYYY-MM-DD, times HH:mm, date-times ISO 8601 with offset.
 */
class Format
{
    public static function date(?DateTimeInterface $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    public static function time(?DateTimeInterface $value, ?string $timezone = null): ?string
    {
        return $value ? CarbonImmutable::instance($value)->setTimezone($timezone ?? Settings::timezone())->format('H:i') : null;
    }

    public static function dateTime(?DateTimeInterface $value, ?string $timezone = null): ?string
    {
        return $value ? CarbonImmutable::instance($value)->setTimezone($timezone ?? Settings::timezone())->toIso8601String() : null;
    }

    public static function money(float|int|string|null $value): float
    {
        return round((float) $value, 2);
    }

    public static function dayName(DateTimeInterface $value): string
    {
        return CarbonImmutable::instance($value)->locale(app()->getLocale())->translatedFormat('l');
    }

    public static function monthName(DateTimeInterface $value): string
    {
        return CarbonImmutable::instance($value)->locale(app()->getLocale())->translatedFormat('F Y');
    }

    public static function fileSize(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => round($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => round($bytes / 1024).' KB',
            default => $bytes.' B',
        };
    }
}
