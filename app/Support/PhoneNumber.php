<?php

namespace App\Support;

/**
 * Phone numbers are stored in international form ("+201093203745"). The dashboard shows them as a country
 * (flag + calling code) and the national part ("1093203745"), so WhatsApp and SMS always have the country code.
 */
class PhoneNumber
{
    /** Country chosen for numbers written without a calling code. */
    public const DefaultCountry = 'EG';

    /**
     * Countries offered in the phone field: ISO code => [calling code, Arabic name, English name].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const Countries = [
        'EG' => ['20', 'مصر', 'Egypt'],
        'SA' => ['966', 'السعودية', 'Saudi Arabia'],
        'AE' => ['971', 'الإمارات', 'United Arab Emirates'],
        'KW' => ['965', 'الكويت', 'Kuwait'],
        'QA' => ['974', 'قطر', 'Qatar'],
        'BH' => ['973', 'البحرين', 'Bahrain'],
        'OM' => ['968', 'عُمان', 'Oman'],
        'JO' => ['962', 'الأردن', 'Jordan'],
        'LB' => ['961', 'لبنان', 'Lebanon'],
        'PS' => ['970', 'فلسطين', 'Palestine'],
        'SY' => ['963', 'سوريا', 'Syria'],
        'IQ' => ['964', 'العراق', 'Iraq'],
        'YE' => ['967', 'اليمن', 'Yemen'],
        'SD' => ['249', 'السودان', 'Sudan'],
        'LY' => ['218', 'ليبيا', 'Libya'],
        'TN' => ['216', 'تونس', 'Tunisia'],
        'DZ' => ['213', 'الجزائر', 'Algeria'],
        'MA' => ['212', 'المغرب', 'Morocco'],
        'TR' => ['90', 'تركيا', 'Turkey'],
        'GB' => ['44', 'المملكة المتحدة', 'United Kingdom'],
        'US' => ['1', 'الولايات المتحدة', 'United States'],
        'DE' => ['49', 'ألمانيا', 'Germany'],
        'FR' => ['33', 'فرنسا', 'France'],
        'IT' => ['39', 'إيطاليا', 'Italy'],
        'IN' => ['91', 'الهند', 'India'],
        'PK' => ['92', 'باكستان', 'Pakistan'],
        'BD' => ['880', 'بنغلاديش', 'Bangladesh'],
        'PH' => ['63', 'الفلبين', 'Philippines'],
    ];

    /**
     * Device time zones => country, to start an empty phone field on the country the admin is in.
     *
     * @var array<string, string>
     */
    public const TimeZoneCountries = [
        'Africa/Cairo' => 'EG', 'Asia/Riyadh' => 'SA', 'Asia/Dubai' => 'AE', 'Asia/Kuwait' => 'KW', 'Asia/Qatar' => 'QA',
        'Asia/Bahrain' => 'BH', 'Asia/Muscat' => 'OM', 'Asia/Amman' => 'JO', 'Asia/Beirut' => 'LB', 'Asia/Gaza' => 'PS',
        'Asia/Hebron' => 'PS', 'Asia/Damascus' => 'SY', 'Asia/Baghdad' => 'IQ', 'Asia/Aden' => 'YE', 'Africa/Khartoum' => 'SD',
        'Africa/Tripoli' => 'LY', 'Africa/Tunis' => 'TN', 'Africa/Algiers' => 'DZ', 'Africa/Casablanca' => 'MA',
        'Europe/Istanbul' => 'TR', 'Europe/London' => 'GB', 'Europe/Berlin' => 'DE', 'Europe/Paris' => 'FR', 'Europe/Rome' => 'IT',
        'Asia/Kolkata' => 'IN', 'Asia/Calcutta' => 'IN', 'Asia/Karachi' => 'PK', 'Asia/Dhaka' => 'BD', 'Asia/Manila' => 'PH',
        'America/New_York' => 'US', 'America/Chicago' => 'US', 'America/Denver' => 'US', 'America/Phoenix' => 'US',
        'America/Los_Angeles' => 'US', 'America/Anchorage' => 'US', 'Pacific/Honolulu' => 'US',
    ];

    public static function callingCode(?string $country): string
    {
        return self::Countries[$country ?? ''][0] ?? self::Countries[self::DefaultCountry][0];
    }

    /**
     * The country's flag as an emoji, built from its ISO code.
     */
    public static function flag(string $country): string
    {
        return implode('', array_map(
            fn (string $letter): string => mb_chr(0x1F1E6 + ord($letter) - ord('A')),
            str_split(strtoupper($country)),
        ));
    }

    /**
     * Shown before the number, e.g. "🇪🇬 +20".
     */
    public static function prefix(?string $country): string
    {
        $country = isset(self::Countries[$country ?? '']) ? $country : self::DefaultCountry;

        return self::flag($country).' +'.self::callingCode($country);
    }

    /**
     * Countries for the phone field's list, named in the current language (and searchable by the other).
     *
     * @return list<array{code: string, flag: string, name: string, otherName: string, dial: string}>
     */
    public static function countryList(): array
    {
        $isArabic = app()->getLocale() === 'ar';

        return collect(self::Countries)
            ->map(fn (array $country, string $code): array => [
                'code' => $code,
                'flag' => self::flag($code),
                'name' => $isArabic ? $country[1] : $country[2],
                'otherName' => $isArabic ? $country[2] : $country[1],
                'dial' => $country[0],
            ])
            ->values()
            ->all();
    }

    /**
     * Splits a stored number into its country and national part: "+201093203745" → ['EG', '1093203745'].
     * A number written without a calling code ("01093203745") is taken as the default country's.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(?string $phone): array
    {
        $phone = trim((string) $phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($phone, '+') || str_starts_with($digits, '00')) {
            $digits = ltrim($digits, '0');

            // The longest calling code that matches wins ("+212…" is Morocco, not a "+2…" country).
            $countries = collect(self::Countries)->sortByDesc(fn (array $country): int => strlen($country[0]));

            foreach ($countries as $code => $country) {
                if (str_starts_with($digits, $country[0])) {
                    return [$code, substr($digits, strlen($country[0]))];
                }
            }

            return [self::DefaultCountry, $digits];
        }

        return [self::DefaultCountry, ltrim($digits, '0')];
    }

    /**
     * The number to store: the country's calling code and the national part without its leading zero
     * (["EG", "01093203745"] → "+201093203745"). A national part that already has a "+" or "00" calling code
     * keeps it. Null when there are no digits.
     */
    public static function join(?string $country, ?string $national): ?string
    {
        $national = trim((string) $national);

        if (str_starts_with($national, '+') || str_starts_with($national, '00')) {
            [$country, $national] = self::split($national);
        }

        $digits = ltrim(preg_replace('/\D+/', '', $national) ?? '', '0');

        if ($digits === '') {
            return null;
        }

        return '+'.self::callingCode($country).$digits;
    }

    /**
     * Any written form of a number ("01093203745", "+20 109 320 3745", "00201093203745") in its stored form.
     */
    public static function normalize(?string $phone): ?string
    {
        [$country, $national] = self::split($phone);

        return self::join($country, $national);
    }

    /**
     * For reading: "+201093203745" → "🇪🇬 +20 1093203745".
     */
    public static function display(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        [$country, $national] = self::split($phone);

        return self::prefix($country).' '.$national;
    }
}
