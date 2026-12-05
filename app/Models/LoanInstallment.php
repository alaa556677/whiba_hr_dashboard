<?php

namespace App\Models;

use App\Enums\InstallmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['loan_id', 'number', 'month', 'amount', 'status', 'payslip_item_id', 'paid_at', 'paid_method'])]
class LoanInstallment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'month' => 'date',
            'amount' => 'float',
            'status' => InstallmentStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * @return BelongsTo<PayslipItem, $this>
     */
    public function payslipItem(): BelongsTo
    {
        return $this->belongsTo(PayslipItem::class);
    }
}
