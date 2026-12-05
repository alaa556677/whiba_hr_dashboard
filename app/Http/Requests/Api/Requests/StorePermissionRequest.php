<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;

class StorePermissionRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::Permission;
    }

    protected function payloadRules(): array
    {
        return [
            'permission_type' => ['required', 'in:late_morning,early_leave,during_shift'],
            'date' => ['required', 'date_format:Y-m-d'],
            'from_time' => ['required', 'date_format:H:i'],
            'to_time' => ['required', 'date_format:H:i', 'after:from_time'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
