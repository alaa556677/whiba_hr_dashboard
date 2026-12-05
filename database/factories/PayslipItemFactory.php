<?php

namespace Database\Factories;

use App\Enums\ItemStatus;
use App\Enums\PayslipItemCategory;
use App\Enums\PayslipItemKind;
use App\Models\Payslip;
use App\Models\PayslipItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayslipItem>
 */
class PayslipItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payslip_id' => Payslip::factory(),
            'kind' => PayslipItemKind::Earning,
            'category' => PayslipItemCategory::Salary,
            'code' => 'basic_salary',
            'title_ar' => 'الراتب الأساسي',
            'title_en' => 'Basic salary',
            'amount' => 10000,
            'status' => ItemStatus::Active,
        ];
    }
}
