<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for API input. Authorization is done by the auth middleware and policies.
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 8+ characters with at least one uppercase letter and one number.
     *
     * @return list<string>
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', 'min:8', 'max:100', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'confirmed'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.regex' => __('validation.password_rules'),
        ];
    }
}
