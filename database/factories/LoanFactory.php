<?php

namespace Database\Factories;

use App\Enums\LoanStatus;
use App\Models\Employee;
use App\Models\Loan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'amount' => 5000,
            'installments_count' => 10,
            'monthly_installment' => 500,
            'start_month' => now()->startOfMonth()->addMonth()->toDateString(),
            'status' => LoanStatus::Active,
            'paid_amount' => 0,
            'remaining_amount' => 5000,
        ];
    }
}
