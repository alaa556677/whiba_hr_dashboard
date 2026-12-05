<?php

namespace App\Http\Requests\Api;

class LoginRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:100'],
            'device_name' => ['required', 'string', 'max:100'],
            'fcm_token' => ['nullable', 'string', 'max:500'],
        ];
    }
}
