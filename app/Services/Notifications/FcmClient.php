<?php

namespace App\Services\Notifications;

use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Firebase Cloud Messaging HTTP v1 client. Authenticates with the service
 * account JSON stored in Settings (fcm_credentials) using an RS256-signed JWT.
 */
class FcmClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function isConfigured(): bool
    {
        return filled(Settings::get('fcm_project_id')) && filled($this->credentials()['private_key'] ?? null);
    }

    /**
     * @param  array<string, string>  $data
     */
    public function send(string $token, string $title, ?string $body, array $data = []): bool
    {
        if (! $this->isConfigured()) {
            Log::info('FCM not configured, push skipped', ['title' => $title]);

            return false;
        }

        $response = Http::withToken($this->accessToken())
            ->timeout(10)
            ->post(sprintf('https://fcm.googleapis.com/v1/projects/%s/messages:send', Settings::get('fcm_project_id')), [
                'message' => [
                    'token' => $token,
                    'notification' => array_filter(['title' => $title, 'body' => $body]),
                    'data' => array_map('strval', $data),
                ],
            ]);

        if ($response->failed()) {
            Log::warning('FCM push failed', ['status' => $response->status(), 'body' => $response->json()]);
        }

        return $response->successful();
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token', now()->addMinutes(50), function (): string {
            $credentials = $this->credentials();
            $now = time();

            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            if (! openssl_sign("{$header}.{$claims}", $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Unable to sign the FCM JWT.');
            }

            $response = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => "{$header}.{$claims}.".$this->base64Url($signature),
            ])->throw();

            return (string) $response->json('access_token');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        $credentials = Settings::get('fcm_credentials');

        return is_array($credentials) ? $credentials : (array) json_decode((string) $credentials, true);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
