<?php

namespace App\Http\Requests\Api;

use App\Enums\RequestType;
use Illuminate\Validation\Rule;

class FormDataRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::enum(RequestType::class)],
        ];
    }
}
