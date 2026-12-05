<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;
use App\Support\Settings;

class StoreAdvanceRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::Advance;
    }

    protected function payloadRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.Settings::float('advance_max_amount')],
            'installments' => ['required', 'integer', 'in:'.implode(',', (array) Settings::get('advance_installment_choices'))],
            'reason' => ['required', 'in:family,medical,education,housing,other'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'agree' => ['required', 'accepted'],
        ];
    }
}
