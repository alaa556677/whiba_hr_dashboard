<?php

namespace App\Http\Resources\Api;

use App\Enums\InstallmentStatus;
use App\Models\Loan;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Loan
 */
class LoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $installments = $this->installments;
        $paid = $installments->where('status', InstallmentStatus::Paid);
        $open = $installments->where('status', '!=', InstallmentStatus::Paid);
        $last = $installments->sortBy('month')->last();

        return [
            'id' => $this->id,
            'amount' => Format::money($this->amount),
            'currency' => Settings::currency(),
            'installments_count' => $this->installments_count,
            'monthly_installment' => Format::money($this->monthly_installment),
            'paid_amount' => Format::money($this->paid_amount),
            'paid_count' => $paid->count(),
            'remaining_amount' => Format::money($this->remaining_amount),
            'remaining_installments' => $open->count(),
            'start_month' => $this->start_month->format('Y-m'),
            'last_installment_month' => $last?->month->format('Y-m'),
            'last_installment_month_name' => $last ? Format::monthName($last->month) : null,
            'reason' => $this->reason,
            'reason_label' => $this->reason ? __('enums.advance_reason.'.$this->reason) : null,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'created_at' => Format::date($this->created_at),
            'schedule' => InstallmentResource::collection($installments)->resolve($request),
        ];
    }
}
