<?php

namespace App\Support;

/**
 * Builds wa.me links that open a WhatsApp chat with a phone number and a message ready to send.
 */
class WhatsApp
{
    /** Country calling code added to local numbers written without one (Egypt). */
    public const DefaultCountryCode = '20';

    /**
     * The phone in the international digits-only form wa.me expects (e.g. "+20 100…" or "0100…" → "20100…"),
     * or null when there is no usable number.
     */
    public static function internationalNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = self::DefaultCountryCode.substr($digits, 1);
        }

        return strlen($digits) >= 8 ? $digits : null;
    }

    public static function chatUrl(?string $phone, string $message): ?string
    {
        $number = self::internationalNumber($phone);

        if ($number === null) {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }
}
