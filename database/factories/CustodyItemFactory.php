<?php

namespace Database\Factories;

use App\Enums\CustodyCategory;
use App\Enums\CustodyCondition;
use App\Models\CustodyItem;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustodyItem>
 */
class CustodyItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'name_ar' => 'لابتوب Dell Latitude 5420',
            'name_en' => 'Dell Latitude 5420 laptop',
            'category' => CustodyCategory::Laptop,
            'serial_number' => 'DL-'.fake()->unique()->numerify('####-#####'),
            'received_at' => fake()->dateTimeBetween('-2 years', '-1 month')->format('Y-m-d'),
            'condition' => CustodyCondition::Good,
        ];
    }

    public function returned(): static
    {
        return $this->state(fn (): array => ['returned_at' => now()->subDay()->toDateString()]);
    }
}
