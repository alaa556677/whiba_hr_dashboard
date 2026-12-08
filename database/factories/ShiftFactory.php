<?php

namespace Database\Factories;

use App\Enums\ShiftPeriod;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Shift '.fake()->unique()->numberBetween(1, 9999),
            'period' => ShiftPeriod::Morning,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'work_days' => [0, 1, 2, 3, 4],
            'grace_minutes' => 0,
        ];
    }
}
