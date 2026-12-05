<?php

namespace Database\Factories;

use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveType>
 */
class LeaveTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('type_????'),
            'name_ar' => 'إجازة '.fake()->word(),
            'name_en' => fake()->word().' leave',
            'yearly_days' => 10,
            'is_paid' => true,
            'deducts_from_salary' => false,
            'requires_attachment' => false,
            'min_notice_days' => 0,
            'allows_half_day' => false,
            'has_balance' => true,
            'is_active' => true,
        ];
    }

    public function annual(): static
    {
        return $this->state(fn (): array => ['code' => 'annual', 'name_ar' => 'سنوية', 'name_en' => 'Annual', 'yearly_days' => 21, 'min_notice_days' => 3, 'allows_half_day' => true]);
    }
}
