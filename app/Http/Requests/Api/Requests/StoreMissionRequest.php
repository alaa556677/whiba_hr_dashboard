<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;

class StoreMissionRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::Mission;
    }

    protected function payloadRules(): array
    {
        return [
            'mission_type' => ['required', 'in:internal,external'],
            'date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_if:mission_type,external', 'date_format:Y-m-d', 'after_or_equal:date'],
            'from_time' => ['nullable', 'required_if:mission_type,internal', 'date_format:H:i'],
            'to_time' => ['nullable', 'required_if:mission_type,internal', 'date_format:H:i', 'after:from_time'],
            'client' => ['required', 'string', 'max:150'],
            'transport' => ['required', 'in:company_car,public_transport,private_car'],
            'purpose' => ['required', 'string', 'max:1000'],
        ];
    }
}
