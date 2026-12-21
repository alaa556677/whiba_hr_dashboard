<?php

namespace App\Services\Leaves;

use App\Enums\AttendanceStatus;
use App\Enums\DeductionCategory;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\AttendanceRecord;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\PublicHoliday;
use App\Services\Attendance\PenaltyService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class LeaveService
{
    public function __construct(private PenaltyService $penalties) {}

    /**
     * The employee's balance for a leave type and year, created from the type's yearly days when missing.
     */
    public function balance(Employee $employee, LeaveType $leaveType, ?int $year = null): LeaveBalance
    {
        $year ??= (int) now()->year;

        return LeaveBalance::query()->firstOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'year' => $year],
            [
                'total_days' => $this->entitledDays($employee, $leaveType, $year),
                'used_days' => 0,
                'booked_days' => 0,
                'expires_at' => CarbonImmutable::create($year, 12, 31)->toDateString(),
            ],
        );
    }

    /**
     * The days of a leave type an employee is entitled to in a year (1 January – 31 December):
     * the full yearly days, or the part of them left from the hire date when hired during that year,
     * rounded to the nearest half day.
     */
    public function entitledDays(Employee $employee, LeaveType $leaveType, int $year): float
    {
        $yearlyDays = $this->yearlyDays($leaveType);
        $hireDate = $employee->hire_date ? CarbonImmutable::parse($employee->hire_date->toDateString()) : null;
        $yearStart = CarbonImmutable::create($year, 1, 1);
        $yearEnd = CarbonImmutable::create($year, 12, 31);

        if ($hireDate === null || $hireDate->lessThanOrEqualTo($yearStart)) {
            return $yearlyDays;
        }

        if ($hireDate->greaterThan($yearEnd)) {
            return 0.0;
        }

        $remainingShare = ($hireDate->diffInDays($yearEnd) + 1) / ($yearStart->diffInDays($yearEnd) + 1);

        return round($yearlyDays * $remainingShare * 2) / 2;
    }

    /**
     * The leave year last opened (by "Renew yearly leaves" or the 1 January reset); the calendar year before any.
     */
    public function currentLeaveYear(): int
    {
        return (int) Settings::get('leave_year', 0) ?: (int) CarbonImmutable::now(Settings::timezone())->year;
    }

    /**
     * The next leave year can only be opened once it has started (1 January).
     */
    public function canRenewLeaveYear(): bool
    {
        return (int) CarbonImmutable::now(Settings::timezone())->year > $this->currentLeaveYear();
    }

    /**
     * Opens the next leave year: new balances for every active employee, with an optional carry-over of annual leave.
     *
     * @return array{year: int, balances: int}
     *
     * @throws \DomainException while the current leave year has not ended
     */
    public function renewLeaveYear(float $maxCarryOverDays = 0): array
    {
        if (! $this->canRenewLeaveYear()) {
            throw new \DomainException('The current leave year has not ended yet.');
        }

        $year = $this->currentLeaveYear() + 1;
        $balances = $this->yearlyReset($year, $maxCarryOverDays);

        return ['year' => $year, 'balances' => $balances];
    }

    public function yearlyDays(LeaveType $leaveType): float
    {
        return match ($leaveType->code) {
            LeaveType::Annual => (float) ($leaveType->yearly_days ?: Settings::get('annual_leave_days')),
            LeaveType::Casual => (float) ($leaveType->yearly_days ?: Settings::get('casual_leave_days')),
            LeaveType::Sick => (float) ($leaveType->yearly_days ?: Settings::get('sick_leave_days')),
            default => (float) $leaveType->yearly_days,
        };
    }

    /**
     * Working days between two dates: weekends (per shift) and public holidays are skipped.
     */
    public function countDays(Employee $employee, CarbonImmutable $from, CarbonImmutable $to, bool $halfDay = false): float
    {
        $days = $this->workingDates($employee, $from, $to)->count();

        if ($halfDay && $days === 1) {
            return 0.5;
        }

        return (float) $days;
    }

    /**
     * @return Collection<int, CarbonImmutable>
     */
    public function workingDates(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $workDays = $employee->shift?->workDays() ?? Settings::workDays();

        $holidays = PublicHoliday::datesBetween($from, $to);

        return collect(CarbonPeriod::create($from, $to))
            ->map(fn ($date): CarbonImmutable => CarbonImmutable::instance($date))
            ->filter(fn (CarbonImmutable $date): bool => in_array($date->dayOfWeek, $workDays, true)
                && ! in_array($date->toDateString(), $holidays, true))
            ->values();
    }

    /**
     * Number of permission requests (pending or approved) in the month of $date.
     */
    public function permissionsUsedInMonth(Employee $employee, CarbonImmutable $date, ?int $exceptRequestId = null): int
    {
        return EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', RequestType::Permission)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved, RequestStatus::Completed])
            ->when($exceptRequestId, fn ($query) => $query->whereKeyNot($exceptRequestId))
            ->get()
            ->filter(fn (EmployeeRequest $request): bool => str_starts_with((string) $request->payloadValue('date'), $date->format('Y-m')))
            ->count();
    }

    /**
     * Final approval of a leave: fill the days as on_leave, move the days to the balance
     * (past days = used, future days = booked), and add a deduction for unpaid leave.
     */
    public function applyApprovedLeave(EmployeeRequest $request): void
    {
        $employee = $request->employee;
        $leaveType = LeaveType::query()->where('code', $request->payloadValue('leave_type'))->firstOrFail();
        $from = CarbonImmutable::parse($request->payloadValue('from_date'));
        $to = CarbonImmutable::parse($request->payloadValue('to_date'));
        $halfDay = (bool) $request->payloadValue('half_day');
        $dayValue = $halfDay ? 0.5 : 1.0;
        $today = CarbonImmutable::now(Settings::timezone())->toDateString();

        $days = ['used' => [], 'booked' => []];

        foreach ($this->workingDates($employee, $from, $to) as $date) {
            $record = AttendanceRecord::query()
                ->where('employee_id', $employee->id)
                ->whereDate('date', $date->toDateString())
                ->first();

            if ($record === null || $record->check_in_at === null) {
                $record ??= new AttendanceRecord(['employee_id' => $employee->id, 'date' => $date->toDateString()]);
                $record->fill([
                    'shift_id' => $employee->shift_id,
                    'status' => AttendanceStatus::OnLeave,
                    'leave_type_id' => $leaveType->id,
                ])->save();
            }

            $key = $date->toDateString() < $today ? 'used' : 'booked';
            $days[$key][$date->year] = ($days[$key][$date->year] ?? 0) + $dayValue;
        }

        if ($leaveType->has_balance) {
            foreach (array_unique([...array_keys($days['used']), ...array_keys($days['booked'])]) as $year) {
                $balance = $this->balance($employee, $leaveType, $year);
                $balance->used_days = round($balance->used_days + ($days['used'][$year] ?? 0), 1);
                $balance->booked_days = round($balance->booked_days + ($days['booked'][$year] ?? 0), 1);
                $balance->save();
            }
        }

        if (! $leaveType->is_paid) {
            $this->addUnpaidLeaveDeductions($request, $employee, $from, $to, $halfDay);
        }
    }

    private function addUnpaidLeaveDeductions(EmployeeRequest $request, Employee $employee, CarbonImmutable $from, CarbonImmutable $to, bool $halfDay): void
    {
        $dailyRate = $this->penalties->dailyRate($employee);

        $this->workingDates($employee, $from, $to)
            ->groupBy(fn (CarbonImmutable $date): string => $date->startOfMonth()->toDateString())
            ->each(function (Collection $dates, string $month) use ($request, $employee, $dailyRate, $halfDay): void {
                $days = $halfDay ? 0.5 : (float) $dates->count();

                Deduction::query()->create([
                    'employee_id' => $employee->id,
                    'month' => $month,
                    'date' => $dates->first()->toDateString(),
                    'category' => DeductionCategory::UnpaidLeave,
                    'days' => $days,
                    'amount' => round($dailyRate * $days, 2),
                    'title_ar' => 'إجازة بدون أجر',
                    'title_en' => 'Unpaid leave',
                    'description_ar' => "{$days} يوم",
                    'description_en' => "{$days} day(s)",
                    'source_type' => $request->getMorphClass(),
                    'source_id' => $request->id,
                    'is_appealable' => false,
                ]);
            });
    }

    /**
     * Yearly reset: a new balance for every active employee and leave type, with an optional carry-over.
     *
     * @return int Balances created or updated
     */
    public function yearlyReset(int $year, float $maxCarryOverDays = 0): int
    {
        $count = 0;
        $leaveTypes = LeaveType::query()->active()->where('has_balance', true)->get();

        Employee::query()->active()->each(function (Employee $employee) use ($year, $maxCarryOverDays, $leaveTypes, &$count): void {
            foreach ($leaveTypes as $leaveType) {
                $previous = LeaveBalance::query()
                    ->where('employee_id', $employee->id)
                    ->where('leave_type_id', $leaveType->id)
                    ->where('year', $year - 1)
                    ->first();

                $carry = $leaveType->code === LeaveType::Annual && $previous
                    ? min($maxCarryOverDays, $previous->available_days)
                    : 0;

                LeaveBalance::query()->updateOrCreate(
                    ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'year' => $year],
                    [
                        'total_days' => $this->entitledDays($employee, $leaveType, $year),
                        'carried_over_days' => $carry,
                        'expires_at' => CarbonImmutable::create($year, 12, 31)->toDateString(),
                    ],
                );
                $count++;
            }
        });

        if ($year > (int) Settings::get('leave_year', 0)) {
            Settings::set(['leave_year' => $year]);
        }

        return $count;
    }
}
