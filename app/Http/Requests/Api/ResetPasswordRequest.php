<?php

namespace App\Http\Requests\Api;

class ResetPasswordRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reset_token' => ['required', 'string', 'max:200'],
            'password' => $this->passwordRules(),
        ];
    }
}
