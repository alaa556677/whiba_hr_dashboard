<?php

namespace App\Http\Requests\Api;

class ForgotPasswordVerifyRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10'],
        ];
    }
}
