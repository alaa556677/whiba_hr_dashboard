<?php

namespace Database\Factories;

use App\Enums\PayrollStatus;
use App\Models\PayrollPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollPeriod>
 */
class PayrollPeriodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'year' => 2026,
            'month' => fake()->unique()->numberBetween(1, 12),
            'pay_date' => '2026-10-01',
            'status' => PayrollStatus::Draft,
        ];
    }
}
