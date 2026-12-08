<?php

namespace App\Http\Resources\Api;

use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Shift
 */
class ShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'period' => $this->period?->value,
            'period_label' => $this->period?->label(),
            'start_time' => $this->startsAt(),
            'end_time' => $this->endsAt(),
            'grace_minutes' => $this->grace_minutes,
            'work_days' => $this->workDays(),
        ];
    }
}
