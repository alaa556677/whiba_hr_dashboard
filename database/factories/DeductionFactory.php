<?php

namespace Database\Factories;

use App\Enums\DeductionCategory;
use App\Enums\ItemStatus;
use App\Models\Deduction;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deduction>
 */
class DeductionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'month' => now()->startOfMonth()->toDateString(),
            'date' => now()->toDateString(),
            'category' => DeductionCategory::Manual,
            'amount' => 100,
            'title_ar' => 'خصم',
            'title_en' => 'Deduction',
            'is_appealable' => true,
            'status' => ItemStatus::Active,
        ];
    }
}
