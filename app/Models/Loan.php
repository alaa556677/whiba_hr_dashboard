<?php

namespace App\Models;

use App\Enums\InstallmentStatus;
use App\Enums\LoanStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'employee_id', 'request_id', 'amount', 'installments_count', 'monthly_installment', 'start_month', 'reason',
    'status', 'paid_amount', 'remaining_amount',
])]
#[ScopedBy([CompanyScope::class])]
class Loan extends Model
{
    use HasFactory, LogsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'installments_count' => 'integer',
            'monthly_installment' => 'float',
            'start_month' => 'date',
            'status' => LoanStatus::class,
            'paid_amount' => 'float',
            'remaining_amount' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<EmployeeRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(EmployeeRequest::class, 'request_id');
    }

    /**
     * @return HasMany<LoanInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('number');
    }

    /**
     * Recompute paid / remaining amounts from the schedule and close the loan when fully paid.
     */
    public function refreshTotals(): void
    {
        $installments = $this->installments()->get();
        $paid = round((float) $installments->where('status', InstallmentStatus::Paid)->sum('amount'), 2);

        $this->paid_amount = $paid;
        $this->remaining_amount = max(0, round($this->amount - $paid, 2));

        if ($this->remaining_amount <= 0 && $this->status === LoanStatus::Active) {
            $this->status = LoanStatus::Closed;
        }

        $this->save();
    }
}
