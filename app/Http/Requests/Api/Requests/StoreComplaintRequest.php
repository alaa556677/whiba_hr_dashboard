<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;

class StoreComplaintRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::Complaint;
    }

    protected function payloadRules(): array
    {
        return [
            'kind' => ['required', 'in:grievance,complaint'],
            'subject' => ['nullable', 'required_if:kind,grievance', 'in:deduction,performance,rejected_request,administrative'],
            'title' => ['required', 'string', 'max:150'],
            'details' => ['required', 'string', 'max:5000'],
            'is_confidential' => ['nullable', 'boolean'],
        ];
    }
}
