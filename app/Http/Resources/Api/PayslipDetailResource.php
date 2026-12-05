<?php

namespace App\Http\Resources\Api;

use App\Enums\PayslipItemKind;
use App\Models\Payslip;
use App\Support\Format;
use Illuminate\Http\Request;

/**
 * @mixin Payslip
 */
class PayslipDetailResource extends PayslipResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $items = $this->activeItems;

        return array_merge(parent::toArray($request), [
            'payment_method' => $this->payment_method->value,
            'payment_method_label' => $this->payment_method->label(),
            'bank_account_last4' => $this->bank_account_last4,
            'earnings_total' => Format::money($this->earnings_total),
            'deductions_total' => Format::money($this->deductions_total),
            'breakdown' => [
                'basic_salary' => Format::money($this->basic_salary),
                'allowances' => Format::money($this->allowances_total),
                'incentives_and_bonuses' => Format::money($this->incentives_total),
                'overtime' => Format::money($this->overtime_total),
                'social_insurance' => Format::money($this->social_insurance),
                'income_tax' => Format::money($this->income_tax),
                'loan_installment' => Format::money($this->loan_installment),
                'late_deduction' => Format::money($this->penalties_total),
            ],
            'earnings' => PayslipItemResource::collection($items->where('kind', PayslipItemKind::Earning)->values())->resolve($request),
            'deductions' => PayslipItemResource::collection($items->where('kind', PayslipItemKind::Deduction)->values())->resolve($request),
            'pdf_url' => route('api.v1.payslips.pdf', ['year' => $this->period->year, 'month' => $this->period->month]),
        ]);
    }
}
