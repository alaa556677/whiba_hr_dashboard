<?php

namespace App\Http\Requests\Api;

/**
 * ?category= filter for documents and notifications.
 */
class CategoryRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
