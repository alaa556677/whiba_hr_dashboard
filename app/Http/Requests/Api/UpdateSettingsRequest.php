<?php

namespace App\Http\Requests\Api;

class UpdateSettingsRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'language' => ['sometimes', 'string', 'in:ar,en'],
            'notifications_enabled' => ['sometimes', 'boolean'],
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
