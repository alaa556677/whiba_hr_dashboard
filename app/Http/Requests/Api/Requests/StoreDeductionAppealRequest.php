<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;

class StoreDeductionAppealRequest extends StoreEmployeeRequest
{
    public function requestType(): RequestType
    {
        return RequestType::DeductionAppeal;
    }

    protected function payloadRules(): array
    {
        return [
            'payslip_item_id' => ['required', 'integer'],
            'reason' => ['required', 'in:mission,permission,qr_problem,calculation_error,other'],
            'details' => ['required', 'string', 'max:5000'],
        ];
    }
}
