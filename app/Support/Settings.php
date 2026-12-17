<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value company settings (spec 4.1 and 4.9). Values typed in the
 * dashboard override the defaults in config/hr.php.
 */
class Settings
{
    private const CACHE_KEY = 'hr.settings';

    public static function get(string $key, mixed $default = null): mixed
    {
        $values = self::all();

        if (array_key_exists($key, $values) && $values[$key] !== null && $values[$key] !== '') {
            return $values[$key];
        }

        return $default ?? config("hr.defaults.{$key}");
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function float(string $key): float
    {
        return (float) self::get($key);
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return Cache::memo()->rememberForever(self::CACHE_KEY, function (): array {
            return Setting::query()->pluck('value', 'key')->all();
        });
    }

    /**
     * Every setting with its live value (stored value or default).
     *
     * @return array<string, mixed>
     */
    public static function withDefaults(): array
    {
        $values = [];

        foreach (array_keys(config('hr.defaults')) as $key) {
            $values[$key] = self::get($key);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function set(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        self::flush();
    }

    public static function flush(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }

    public static function currency(): string
    {
        return (string) self::get('currency');
    }

    /**
     * The company name from the settings, in the current locale.
     */
    public static function companyName(): string
    {
        return (string) self::get('company_name_'.(app()->getLocale() === 'en' ? 'en' : 'ar'));
    }

    public static function timezone(): string
    {
        return (string) self::get('timezone');
    }

    /**
     * @return list<int>
     */
    public static function workDays(): array
    {
        return array_map('intval', (array) self::get('work_days'));
    }
}
