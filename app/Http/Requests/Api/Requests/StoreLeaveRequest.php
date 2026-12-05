<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;
use Illuminate\Validation\Rule;

class StoreLeaveRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::Leave;
    }

    protected function payloadRules(): array
    {
        return [
            'leave_type' => ['required', 'string', Rule::exists('leave_types', 'code')->where('is_active', true)->whereNull('deleted_at')],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'half_day' => ['nullable', 'boolean'],
            'substitute_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
