<?php

namespace App\Services\Notifications;

use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends SMS through the HTTP gateway configured in Settings (sms_driver = http),
 * or writes them to the log (sms_driver = log, the default).
 */
class SmsSender
{
    public function send(string $phone, string $message): bool
    {
        if (Settings::get('sms_driver') !== 'http' || blank(Settings::get('sms_api_url'))) {
            Log::info('SMS (log driver)', ['phone' => $phone, 'message' => $message]);

            return true;
        }

        $response = Http::withToken((string) Settings::get('sms_api_key'))
            ->timeout(10)
            ->post((string) Settings::get('sms_api_url'), [
                'to' => $phone,
                'from' => Settings::get('sms_sender'),
                'message' => $message,
            ]);

        if ($response->failed()) {
            Log::warning('SMS sending failed', ['phone' => $phone, 'status' => $response->status()]);
        }

        return $response->successful();
    }
}
