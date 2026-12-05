<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;

class StoreCertificateRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::Certificate;
    }

    protected function payloadRules(): array
    {
        return [
            'addressed_to' => ['required', 'in:bank,embassy,government,to_whom_it_may_concern'],
            'entity_name' => ['nullable', 'string', 'max:150'],
            'language' => ['required', 'in:ar,en'],
            'copies' => ['required', 'integer', 'between:1,5'],
            'period' => ['required', 'in:current_month,last_3_months,last_6_months,last_year'],
            'show_details' => ['required', 'boolean'],
            'delivery' => ['required', 'in:pdf,stamped'],
        ];
    }
}
