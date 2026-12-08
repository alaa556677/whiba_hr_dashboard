<?php

namespace App\Services\Geocoding;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Turns what the admin wrote into coordinates: pasted coordinates or a Google Maps
 * link are read directly; a place name (e.g. "الدفنيه") is looked up with OpenStreetMap Nominatim.
 */
class PlaceGeocoder
{
    /**
     * @return array{latitude: float, longitude: float, label: string}|null
     */
    public function find(string $place): ?array
    {
        if (blank($place)) {
            return null;
        }

        return $this->coordinatesIn($place) ?? $this->search($place);
    }

    /**
     * "30.0444, 31.2357", or a Google Maps link containing "@30.0444,31.2357" or "q=30.0444,31.2357".
     *
     * @return array{latitude: float, longitude: float, label: string}|null
     */
    private function coordinatesIn(string $text): ?array
    {
        $number = '(-?\d{1,3}(?:\.\d+)?)';

        if (! preg_match('/^\s*'.$number.'\s*[,،]\s*'.$number.'\s*$/u', $text, $matches)
            && ! preg_match('/(?:@|[?&](?:q|query|ll)=)'.$number.',\s*'.$number.'/', $text, $matches)
            && ! preg_match('/!3d'.$number.'!4d'.$number.'/', $text, $matches)) {
            return null;
        }

        [$latitude, $longitude] = [(float) $matches[1], (float) $matches[2]];

        if (abs($latitude) > 90 || abs($longitude) > 180) {
            return null;
        }

        return ['latitude' => round($latitude, 7), 'longitude' => round($longitude, 7), 'label' => "{$latitude}, {$longitude}"];
    }

    /**
     * @return array{latitude: float, longitude: float, label: string}|null
     */
    private function search(string $place): ?array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => config('services.geocoding.user_agent')])
                ->timeout(10)
                ->get(config('services.geocoding.url'), array_filter([
                    'q' => $place,
                    'format' => 'jsonv2',
                    'limit' => 1,
                    'accept-language' => 'ar,en',
                    'countrycodes' => config('services.geocoding.countries'),
                ]));
        } catch (ConnectionException $exception) {
            Log::warning('Geocoding failed', ['message' => $exception->getMessage()]);

            return null;
        }

        $result = $response->successful() ? $response->json('0') : null;

        if (! is_array($result) || ! isset($result['lat'], $result['lon'])) {
            return null;
        }

        return [
            'latitude' => round((float) $result['lat'], 7),
            'longitude' => round((float) $result['lon'], 7),
            'label' => (string) ($result['display_name'] ?? $place),
        ];
    }
}
