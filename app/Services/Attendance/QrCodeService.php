<?php

namespace App\Services\Attendance;

use App\Enums\QrMode;
use App\Exceptions\ApiException;
use App\Models\AttendanceSite;
use Carbon\CarbonImmutable;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Builds and verifies the attendance QR codes (spec 5).
 *
 * Rotating: {"site": uuid, "time": ISO-8601 Z, "sig": HMAC-SHA256("site|time", qr_secret)}
 * Static:   {"site": uuid, "v": version,        "sig": HMAC-SHA256("site|v", qr_secret)}
 */
class QrCodeService
{
    /** JSON keys the app reads a time from. */
    private const TIME_KEYS = ['time', 'timestamp', 'ts', 'date', 'datetime', 'generated_at'];

    /**
     * @return array<string, int|string>
     */
    public function payload(AttendanceSite $site, ?CarbonImmutable $at = null): array
    {
        if ($site->qr_mode === QrMode::Static) {
            return [
                'site' => $site->uuid,
                'v' => $site->qr_version,
                'sig' => $this->sign($site, (string) $site->qr_version),
            ];
        }

        $time = ($at ?? CarbonImmutable::now())->utc()->format('Y-m-d\TH:i:s\Z');

        return [
            'site' => $site->uuid,
            'time' => $time,
            'sig' => $this->sign($site, $time),
        ];
    }

    public function content(AttendanceSite $site, ?CarbonImmutable $at = null): string
    {
        return (string) json_encode($this->payload($site, $at), JSON_UNESCAPED_SLASHES);
    }

    public function sign(AttendanceSite $site, string $value): string
    {
        return hash_hmac('sha256', "{$site->uuid}|{$value}", $site->qr_secret);
    }

    /**
     * Verify a scanned code against the server clock.
     *
     * @return array{site: AttendanceSite, time: CarbonImmutable|null}
     *
     * @throws ApiException invalid_code | expired_code
     */
    public function verify(string $code, int $maxAgeSeconds, ?CarbonImmutable $now = null): array
    {
        $payload = json_decode($code, true);

        if (! is_array($payload) || ! is_string($payload['site'] ?? null) || ! is_string($payload['sig'] ?? null)) {
            throw new ApiException('invalid_code');
        }

        $site = AttendanceSite::query()->active()->where('uuid', $payload['site'])->first();

        if ($site === null) {
            throw new ApiException('invalid_code');
        }

        if ($site->qr_mode === QrMode::Static) {
            $version = (string) ($payload['v'] ?? '');

            if ($version !== (string) $site->qr_version || ! hash_equals($this->sign($site, $version), $payload['sig'])) {
                throw new ApiException('invalid_code');
            }

            return ['site' => $site, 'time' => null];
        }

        $rawTime = Arr::first(self::TIME_KEYS, fn (string $key): bool => isset($payload[$key]));
        $timeValue = $rawTime !== null ? (string) $payload[$rawTime] : null;

        if ($timeValue === null || ! hash_equals($this->sign($site, $timeValue), $payload['sig'])) {
            throw new ApiException('invalid_code');
        }

        $time = $this->parseTime($timeValue);

        if ($time === null) {
            throw new ApiException('invalid_code');
        }

        $now ??= CarbonImmutable::now();

        if (abs($now->diffInSeconds($time)) > $maxAgeSeconds) {
            throw new ApiException('expired_code', 422, ['minutes' => (int) ceil($maxAgeSeconds / 60)]);
        }

        return ['site' => $site, 'time' => $time];
    }

    public function svg(string $content, int $size = 360): string
    {
        return $this->builder($content, $size, new SvgWriter)->build()->getString();
    }

    public function png(string $content, int $size = 600): string
    {
        return $this->builder($content, $size, new PngWriter)->build()->getString();
    }

    private function builder(string $content, int $size, PngWriter|SvgWriter $writer): Builder
    {
        return new Builder(
            writer: $writer,
            data: $content,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 12,
            foregroundColor: new Color(26, 26, 24),
            backgroundColor: new Color(255, 255, 255),
        );
    }

    private function parseTime(string $value): ?CarbonImmutable
    {
        try {
            if (is_numeric($value)) {
                $timestamp = (int) $value;

                // Milliseconds since epoch.
                return CarbonImmutable::createFromTimestampUTC($timestamp > 9_999_999_999 ? intdiv($timestamp, 1000) : $timestamp);
            }

            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
