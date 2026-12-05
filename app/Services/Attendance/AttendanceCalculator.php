<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\AttendanceRecord;
use App\Models\EmployeeRequest;
use App\Models\PublicHoliday;
use App\Models\Shift;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Computes late / early-leave / worked / overtime minutes and the status of a day
 * from the shift, the site time zone, holidays and approved permissions/missions.
 */
class AttendanceCalculator
{
    /** Statuses set without punches (leave, mission, holiday…), kept when there is no check-in. */
    private const NON_PUNCH_STATUSES = [
        AttendanceStatus::OnLeave,
        AttendanceStatus::Mission,
        AttendanceStatus::Holiday,
        AttendanceStatus::Weekend,
        AttendanceStatus::Absent,
    ];

    public function recompute(AttendanceRecord $record): AttendanceRecord
    {
        $record->loadMissing(['employee', 'shift', 'checkInSite']);

        $shift = $record->shift ?? $record->employee?->shift;
        $timezone = $record->timezone();
        $date = CarbonImmutable::parse($record->date->format('Y-m-d'), $timezone)->startOfDay();

        $record->fill([
            'late_minutes' => 0,
            'early_leave_minutes' => 0,
            'worked_minutes' => 0,
            'overtime_minutes' => 0,
        ]);

        if ($record->check_in_at === null) {
            if (! in_array($record->status, self::NON_PUNCH_STATUSES, true)) {
                $record->status = AttendanceStatus::NoRecord;
            }
            $record->save();

            return $record;
        }

        $checkIn = CarbonImmutable::instance($record->check_in_at)->setTimezone($timezone);
        $checkOut = $record->check_out_at ? CarbonImmutable::instance($record->check_out_at)->setTimezone($timezone) : null;

        if ($checkOut !== null && $checkOut->greaterThan($checkIn)) {
            $record->worked_minutes = (int) floor($checkIn->diffInMinutes($checkOut));
        }

        $isWorkDay = $shift ? $shift->isWorkDay($date->dayOfWeek) : in_array($date->dayOfWeek, Settings::workDays(), true);
        $isHoliday = PublicHoliday::isHoliday($date->toDateString());

        if (! $isWorkDay || $isHoliday) {
            // Work on a day off is all overtime.
            $record->overtime_minutes = $record->worked_minutes;
            $record->status = $isHoliday ? AttendanceStatus::Holiday : AttendanceStatus::Weekend;
            $record->save();

            return $record;
        }

        $excuses = $this->approvedExcuses($record, $date);

        if ($excuses->contains(fn (EmployeeRequest $request): bool => $request->type === RequestType::Mission && $request->payloadValue('mission_type') === 'external')) {
            $record->status = AttendanceStatus::Mission;
            $record->save();

            return $record;
        }

        if ($shift !== null) {
            [$start, $end] = $this->shiftBounds($shift, $date);

            $late = (int) floor($start->diffInMinutes($checkIn));
            $record->late_minutes = $late > $shift->grace_minutes ? $late : 0;

            if ($checkOut !== null) {
                $record->early_leave_minutes = max(0, (int) floor($checkOut->diffInMinutes($end)));
                $record->overtime_minutes = max(0, (int) floor($end->diffInMinutes($checkOut)));
            }

            $this->applyExcuses($record, $excuses, $shift);
        }

        $record->status = match (true) {
            $record->leave_type_id !== null => AttendanceStatus::OnLeave,
            $record->late_minutes > 0 => AttendanceStatus::Late,
            default => AttendanceStatus::Regular,
        };

        $record->save();

        return $record;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function shiftBounds(Shift $shift, CarbonImmutable $date): array
    {
        $start = $date->setTimeFromTimeString($shift->startsAt());
        $end = $date->setTimeFromTimeString($shift->endsAt());

        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return [$start, $end];
    }

    /**
     * Approved permissions and missions of that day.
     *
     * @return Collection<int, EmployeeRequest>
     */
    public function approvedExcuses(AttendanceRecord $record, CarbonImmutable $date): Collection
    {
        $day = $date->toDateString();

        return EmployeeRequest::query()
            ->where('employee_id', $record->employee_id)
            ->whereIn('type', [RequestType::Permission, RequestType::Mission])
            ->whereIn('status', [RequestStatus::Approved, RequestStatus::Completed])
            ->get()
            ->filter(function (EmployeeRequest $request) use ($day): bool {
                $from = (string) $request->payloadValue('date');
                $to = (string) ($request->payloadValue('end_date') ?: $from);

                return $from !== '' && $from <= $day && $day <= $to;
            })
            ->values();
    }

    /**
     * @param  Collection<int, EmployeeRequest>  $excuses
     */
    private function applyExcuses(AttendanceRecord $record, Collection $excuses, Shift $shift): void
    {
        foreach ($excuses as $request) {
            $kind = $request->type === RequestType::Permission
                ? (string) $request->payloadValue('permission_type')
                : 'mission';

            $from = substr((string) $request->payloadValue('from_time'), 0, 5);
            $to = substr((string) $request->payloadValue('to_time'), 0, 5);

            $coversStart = $kind === 'late_morning' || ($kind === 'mission' && $from !== '' && $from <= $shift->startsAt());
            $coversEnd = $kind === 'early_leave' || ($kind === 'mission' && $to !== '' && $to >= $shift->endsAt());

            if ($coversStart) {
                $record->late_minutes = 0;
            }

            if ($coversEnd) {
                $record->early_leave_minutes = 0;
            }
        }
    }
}
