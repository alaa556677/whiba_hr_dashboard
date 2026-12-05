<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\NotificationCategory;
use App\Enums\RequestType;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\PenaltyRule;
use App\Models\PublicHoliday;
use App\Services\Notifications\NotificationService;
use App\Support\Settings;
use Carbon\CarbonImmutable;

/**
 * Nightly job (attendance:close-day): marks absences and days off, flags missing
 * check-outs, moves leave days from booked to used, applies late penalties and alerts.
 */
class CloseDayService
{
    public function __construct(
        private AttendanceCalculator $calculator,
        private PenaltyService $penalties,
        private NotificationService $notifications,
    ) {}

    /**
     * @return array{closed: int, absent: int, missing_checkout: int, penalties: int}
     */
    public function close(CarbonImmutable $date): array
    {
        $stats = ['closed' => 0, 'absent' => 0, 'missing_checkout' => 0, 'penalties' => 0];
        $isHoliday = PublicHoliday::isHoliday($date->toDateString());

        Employee::query()
            ->active()
            ->with('shift')
            ->where(fn ($query) => $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $date->toDateString()))
            ->each(function (Employee $employee) use ($date, $isHoliday, &$stats): void {
                $record = AttendanceRecord::query()
                    ->where('employee_id', $employee->id)
                    ->whereDate('date', $date->toDateString())
                    ->first();

                if ($record?->closed_at !== null) {
                    return;
                }

                $record ??= new AttendanceRecord([
                    'employee_id' => $employee->id,
                    'date' => $date->toDateString(),
                    'shift_id' => $employee->shift_id,
                    'status' => AttendanceStatus::NoRecord,
                ]);

                $this->closeRecord($employee, $record, $date, $isHoliday, $stats);
                $record->closed_at = now();
                $record->save();
                $stats['closed']++;
            });

        return $stats;
    }

    /**
     * @param  array{closed: int, absent: int, missing_checkout: int, penalties: int}  $stats
     */
    private function closeRecord(Employee $employee, AttendanceRecord $record, CarbonImmutable $date, bool $isHoliday, array &$stats): void
    {
        $isWorkDay = $employee->shift
            ? $employee->shift->isWorkDay($date->dayOfWeek)
            : in_array($date->dayOfWeek, Settings::workDays(), true);

        if ($record->status === AttendanceStatus::OnLeave && $record->leave_type_id !== null) {
            $this->moveBookedLeaveToUsed($employee, $record->leave_type_id, $date);

            return;
        }

        if ($record->check_in_at === null) {
            $excuses = $this->calculator->approvedExcuses($record, $date);

            $record->status = match (true) {
                $isHoliday => AttendanceStatus::Holiday,
                ! $isWorkDay => AttendanceStatus::Weekend,
                $excuses->contains(fn ($request): bool => $request->type === RequestType::Mission) => AttendanceStatus::Mission,
                in_array($record->status, [AttendanceStatus::Mission, AttendanceStatus::OnLeave], true) => $record->status,
                default => AttendanceStatus::Absent,
            };

            if ($record->status === AttendanceStatus::Absent) {
                $record->save();
                $stats['absent']++;
                if ($this->penalties->apply($employee, PenaltyRule::Absence, $date, $record)) {
                    $stats['penalties']++;
                }
            }

            return;
        }

        if ($record->check_out_at === null && $isWorkDay && ! $isHoliday) {
            $record->save();
            $stats['missing_checkout']++;

            $this->notifications->notify($employee, NotificationCategory::Attendance, 'missing_checkout', [
                'date' => $this->localizedDate($date),
            ], ['attendance_record_id' => $record->id, 'date' => $date->toDateString()]);

            if ($this->penalties->apply($employee, PenaltyRule::NoCheckout, $date, $record)) {
                $stats['penalties']++;
            }
        }

        $record->save();

        if ($record->late_minutes > 0) {
            $this->handleLateness($employee, $record, $date, $stats);
        }
    }

    /**
     * Lateness within the monthly allowance only consumes it; past the allowance it is a violation.
     *
     * @param  array{closed: int, absent: int, missing_checkout: int, penalties: int}  $stats
     */
    private function handleLateness(Employee $employee, AttendanceRecord $record, CarbonImmutable $date, array &$stats): void
    {
        $allowance = Settings::int('late_allowance_minutes');

        $usedThisMonth = (int) AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $date->startOfMonth()->toDateString())
            ->whereDate('date', '<=', $date->toDateString())
            ->sum('late_minutes');

        if ($usedThisMonth > $allowance) {
            if ($this->penalties->apply($employee, PenaltyRule::Late, $date, $record)) {
                $stats['penalties']++;
            }

            return;
        }

        $this->notifications->notify($employee, NotificationCategory::Attendance, 'late_allowance_left', [
            'minutes' => $allowance - $usedThisMonth,
        ], ['attendance_record_id' => $record->id]);
    }

    private function moveBookedLeaveToUsed(Employee $employee, int $leaveTypeId, CarbonImmutable $date): void
    {
        $balance = LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveTypeId)
            ->where('year', $date->year)
            ->first();

        if ($balance === null || $balance->booked_days <= 0) {
            return;
        }

        $day = min(1.0, $balance->booked_days);
        $balance->booked_days = round($balance->booked_days - $day, 1);
        $balance->used_days = round($balance->used_days + $day, 1);
        $balance->save();
    }

    private function localizedDate(CarbonImmutable $date): array
    {
        return [
            'ar' => $date->locale('ar')->translatedFormat('j F'),
            'en' => $date->locale('en')->translatedFormat('j F'),
        ];
    }
}
