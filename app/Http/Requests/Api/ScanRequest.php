<?php

namespace App\Http\Requests\Api;

class ScanRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:2000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
            'is_mocked' => ['required', 'boolean'],
            'client_time' => ['nullable', 'string', 'max:50'],
        ];
    }
}
