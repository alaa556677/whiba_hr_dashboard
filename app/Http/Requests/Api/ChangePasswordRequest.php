<?php

namespace App\Http\Requests\Api;

class ChangePasswordRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => [...$this->passwordRules(), 'different:current_password'],
        ];
    }
}
