<?php

namespace Database\Factories;

use App\Models\PublicHoliday;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PublicHoliday>
 */
class PublicHolidayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name_ar' => 'عطلة '.fake()->word(),
            'name_en' => fake()->word().' holiday',
            'date' => now()->addDays(10)->toDateString(),
        ];
    }
}
