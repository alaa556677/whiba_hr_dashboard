<?php

namespace Database\Factories;

use App\Enums\InstallmentStatus;
use App\Models\Loan;
use App\Models\LoanInstallment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoanInstallment>
 */
class LoanInstallmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'loan_id' => Loan::factory(),
            'number' => 1,
            'month' => now()->startOfMonth()->addMonth()->toDateString(),
            'amount' => 500,
            'status' => InstallmentStatus::Current,
        ];
    }
}
