<?php

namespace App\Http\Resources\Api;

use App\Models\AttendanceRecord;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AttendanceRecord
 */
class AttendanceDayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = $this->checkInSite?->timezone;

        return [
            'id' => $this->id,
            'date' => Format::date($this->date),
            'day_name' => Format::dayName($this->date),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'check_in' => Format::time($this->check_in_at, $timezone),
            'check_out' => Format::time($this->check_out_at, $this->checkOutSite?->timezone ?? $timezone),
            'check_in_at' => Format::dateTime($this->check_in_at, $timezone),
            'check_out_at' => Format::dateTime($this->check_out_at, $timezone),
            'check_in_site' => $this->checkInSite?->name,
            'check_out_site' => $this->checkOutSite?->name,
            'check_in_method' => $this->check_in_method?->value,
            'check_out_method' => $this->check_out_method?->value,
            'late_minutes' => $this->late_minutes,
            'early_leave_minutes' => $this->early_leave_minutes,
            'worked_minutes' => $this->worked_minutes,
            'overtime_minutes' => $this->overtime_minutes,
            'leave_type' => $this->leaveType?->name,
        ];
    }
}
