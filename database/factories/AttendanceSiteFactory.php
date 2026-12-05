<?php

namespace Database\Factories;

use App\Enums\QrMode;
use App\Models\AttendanceSite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceSite>
 */
class AttendanceSiteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name_ar' => 'موقع '.fake()->word(),
            'name_en' => fake()->city().' site',
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'radius_meters' => 50,
            'timezone' => 'Africa/Cairo',
            'is_active' => true,
            'qr_mode' => QrMode::Rotating,
            'qr_rotation_seconds' => 30,
        ];
    }

    public function static(): static
    {
        return $this->state(fn (): array => ['qr_mode' => QrMode::Static]);
    }
}
