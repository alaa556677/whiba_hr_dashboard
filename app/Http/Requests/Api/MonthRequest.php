<?php

namespace App\Http\Requests\Api;

/**
 * ?month=YYYY-MM (defaults to the current month).
 */
class MonthRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m'],
            'filter' => ['nullable', 'in:all,salary,incentives,bonuses'],
        ];
    }
}
