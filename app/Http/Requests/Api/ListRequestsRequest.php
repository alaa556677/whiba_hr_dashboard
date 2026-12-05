<?php

namespace App\Http\Requests\Api;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use Illuminate\Validation\Rule;

class ListRequestsRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::enum(RequestType::class)],
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
