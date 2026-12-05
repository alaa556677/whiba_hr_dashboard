<?php

namespace App\Filament\Resources;

use Filament\Resources\Resource;

/**
 * Labels are written in English and translated through lang/ar.json, so the
 * dashboard is Arabic (RTL) by default and English when switched.
 */
abstract class BaseResource extends Resource
{
    protected static string $labelKey = '';

    protected static string $pluralLabelKey = '';

    protected static ?string $groupKey = null;

    public static function getModelLabel(): string
    {
        return __(static::$labelKey);
    }

    public static function getPluralModelLabel(): string
    {
        return __(static::$pluralLabelKey);
    }

    public static function getNavigationGroup(): ?string
    {
        return static::$groupKey ? __(static::$groupKey) : null;
    }
}
