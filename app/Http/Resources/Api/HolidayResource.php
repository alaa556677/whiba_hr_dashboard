<?php

namespace App\Http\Resources\Api;

use App\Models\PublicHoliday;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PublicHoliday
 */
class HolidayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'date' => Format::date($this->date),
            'day_name' => Format::dayName($this->date),
            'end_date' => $this->end_date ? Format::date($this->end_date) : null,
            'end_day_name' => $this->end_date ? Format::dayName($this->end_date) : null,
            'days' => $this->daysCount(),
            'is_paid' => $this->is_paid,
            'note' => $this->translated('description') ?: __($this->is_paid ? 'api.not_deducted' : 'api.unpaid_holiday'),
        ];
    }
}
