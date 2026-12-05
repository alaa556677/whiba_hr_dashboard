<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;

class StoreEarlyPaymentRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::EarlyPayment;
    }

    protected function payloadRules(): array
    {
        return [
            'loan_id' => ['required', 'integer'],
            'mode' => ['required', 'in:full,partial'],
            'amount' => ['nullable', 'required_if:mode,partial', 'numeric', 'gt:0'],
            'method' => ['required', 'in:next_pay,bank_transfer,cash'],
        ];
    }
}
