<?php

namespace App\Http\Requests\Api;

class OtpVerifyRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'max:10'],
            'device_name' => ['required', 'string', 'max:100'],
            'fcm_token' => ['nullable', 'string', 'max:500'],
        ];
    }
}
