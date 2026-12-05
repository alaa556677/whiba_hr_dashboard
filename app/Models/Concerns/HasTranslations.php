<?php

namespace App\Models\Concerns;

/**
 * Content typed by admins is stored twice: {field}_ar and {field}_en.
 * These helpers read it in the current locale, falling back to the other language.
 */
trait HasTranslations
{
    public function translated(string $field, ?string $locale = null): ?string
    {
        $locale = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
        $fallback = $locale === 'en' ? 'ar' : 'en';

        $value = $this->getAttribute("{$field}_{$locale}");

        return filled($value) ? $value : $this->getAttribute("{$field}_{$fallback}");
    }

    /**
     * The database column holding {field} in the current locale, e.g. "name_ar".
     */
    public static function localizedColumn(string $field = 'name'): string
    {
        return $field.'_'.(app()->getLocale() === 'en' ? 'en' : 'ar');
    }
}
