<?php

namespace Database\Factories;

use App\Enums\IncentiveType;
use App\Models\Employee;
use App\Models\Incentive;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Incentive>
 */
class IncentiveFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'type' => IncentiveType::Incentive,
            'title_ar' => 'حافز أداء',
            'title_en' => 'Performance incentive',
            'amount' => 500,
            'month' => now()->startOfMonth()->toDateString(),
        ];
    }
}
