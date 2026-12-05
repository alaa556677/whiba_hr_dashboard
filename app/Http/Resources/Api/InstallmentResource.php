<?php

namespace App\Http\Resources\Api;

use App\Models\LoanInstallment;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoanInstallment
 */
class InstallmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'month' => $this->month->format('Y-m'),
            'month_name' => Format::monthName($this->month),
            'amount' => Format::money($this->amount),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
        ];
    }
}
