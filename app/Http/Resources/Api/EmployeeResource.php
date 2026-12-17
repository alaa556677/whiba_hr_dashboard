<?php

namespace App\Http\Resources\Api;

use App\Models\Employee;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['jobTitle', 'department', 'manager', 'shift', 'company']);

        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'username' => $this->username,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'initials' => $this->initials,
            'avatar_url' => $this->avatar_url,
            'email' => $this->email,
            'phone' => $this->phone,
            'job_title' => $this->jobTitle?->name,
            'department' => $this->department?->name,
            'hire_date' => Format::date($this->hire_date),
            'company' => [
                'id' => $this->company?->uuid,
                'name' => $this->company?->name ?? Settings::companyName(),
            ],
            'direct_manager' => $this->manager ? [
                'id' => $this->manager->id,
                'name' => $this->manager->full_name,
                'job_title' => $this->manager->jobTitle?->name,
            ] : null,
            'shift' => $this->shift ? new ShiftResource($this->shift) : null,
            'language' => $this->language,
            'notifications_enabled' => $this->notifications_enabled,
            'must_change_password' => $this->must_change_password,
        ];
    }
}
