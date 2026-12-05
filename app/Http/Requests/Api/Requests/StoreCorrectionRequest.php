<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;

class StoreCorrectionRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::Correction;
    }

    protected function payloadRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'missing_punch' => ['required', 'in:check_in,check_out'],
            'actual_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'in:forgot,camera,mission,other'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
