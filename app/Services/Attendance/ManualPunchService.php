<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Manual check-in / check-out entered by an admin (spec 7.7). A note is required
 * and the change is kept in the activity log.
 */
class ManualPunchService
{
    public function __construct(private AttendanceCalculator $calculator) {}

    /**
     * @param  string|null  $checkIn  local time "H:i"
     * @param  string|null  $checkOut  local time "H:i"
     */
    public function punch(Employee $employee, CarbonImmutable $date, ?string $checkIn, ?string $checkOut, string $note, User $user): AttendanceRecord
    {
        $record = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $date->toDateString())
            ->first()
            ?? new AttendanceRecord([
                'employee_id' => $employee->id,
                'date' => $date->toDateString(),
                'shift_id' => $employee->shift_id,
            ]);

        $timezone = $record->timezone();
        $at = fn (string $time): CarbonImmutable => CarbonImmutable::parse($date->toDateString().' '.$time, $timezone)->utc();

        if (filled($checkIn)) {
            $record->check_in_at = $at($checkIn);
            $record->check_in_method = AttendanceMethod::Manual;
        }

        if (filled($checkOut)) {
            $checkOutAt = $at($checkOut);

            if ($record->check_in_at !== null && $checkOutAt->lessThanOrEqualTo($record->check_in_at)) {
                $checkOutAt = $checkOutAt->addDay();
            }

            $record->check_out_at = $checkOutAt;
            $record->check_out_method = AttendanceMethod::Manual;
        }

        $record->notes = trim(($record->notes ? $record->notes."\n" : '').$note);
        $record->edited_by = $user->id;

        return $this->calculator->recompute($record);
    }
}
