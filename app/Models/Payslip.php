<?php

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Enums\PayslipItemCategory;
use App\Enums\PayslipItemKind;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'payroll_period_id', 'employee_id', 'basic_salary', 'allowances_total', 'incentives_total', 'overtime_total',
    'earnings_total', 'social_insurance', 'income_tax', 'loan_installment', 'penalties_total', 'deductions_total',
    'net', 'payment_method', 'bank_account_last4', 'status', 'pdf_path',
])]
#[ScopedBy([CompanyScope::class])]
class Payslip extends Model
{
    use HasFactory, LogsChanges;

    protected function casts(): array
    {
        return [
            'basic_salary' => 'float',
            'allowances_total' => 'float',
            'incentives_total' => 'float',
            'overtime_total' => 'float',
            'earnings_total' => 'float',
            'social_insurance' => 'float',
            'income_tax' => 'float',
            'loan_installment' => 'float',
            'penalties_total' => 'float',
            'deductions_total' => 'float',
            'net' => 'float',
            'payment_method' => PaymentMethod::class,
            'status' => PayrollStatus::class,
        ];
    }

    /**
     * @return BelongsTo<PayrollPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return HasMany<PayslipItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PayslipItem::class);
    }

    /**
     * @return HasMany<PayslipItem, $this>
     */
    public function activeItems(): HasMany
    {
        return $this->items()->where('status', ItemStatus::Active);
    }

    /**
     * Recompute every total from the active items.
     */
    public function recalculate(): void
    {
        $items = $this->activeItems()->get();

        $sum = fn (array $categories): float => round((float) $items
            ->filter(fn (PayslipItem $item): bool => in_array($item->category, $categories, true))
            ->sum('amount'), 2);

        $earnings = round((float) $items->where('kind', PayslipItemKind::Earning)->sum('amount'), 2);
        $deductions = round((float) $items->where('kind', PayslipItemKind::Deduction)->sum('amount'), 2);

        $this->fill([
            'basic_salary' => $sum([PayslipItemCategory::Salary]),
            'allowances_total' => $sum([PayslipItemCategory::Allowance]),
            'incentives_total' => $sum([PayslipItemCategory::Incentive, PayslipItemCategory::Bonus]),
            'overtime_total' => $sum([PayslipItemCategory::Overtime]),
            'earnings_total' => $earnings,
            'social_insurance' => round((float) $items->where('code', 'social_insurance')->sum('amount'), 2),
            'income_tax' => round((float) $items->where('code', 'income_tax')->sum('amount'), 2),
            'loan_installment' => $sum([PayslipItemCategory::Installment]),
            'penalties_total' => $sum([PayslipItemCategory::Penalty, PayslipItemCategory::UnpaidLeave]),
            'deductions_total' => $deductions,
            'net' => round($earnings - $deductions, 2),
        ])->save();
    }
}
