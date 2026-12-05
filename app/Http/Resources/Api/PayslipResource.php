<?php

namespace App\Http\Resources\Api;

use App\Models\Payslip;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payslip
 */
class PayslipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $period = $this->period;

        return [
            'id' => $this->id,
            'year' => $period->year,
            'month' => $period->month,
            'month_name' => Format::monthName($period->firstDay()),
            'net' => Format::money($this->net),
            'currency' => Settings::currency(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'pay_date' => Format::date($period->pay_date),
        ];
    }
}
