<?php

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\DeductionCategory;
use App\Enums\RequestStatus;
use App\Enums\RequestStepName;
use App\Enums\RequestType;
use App\Enums\StepStatus;
use App\Models\AttendanceRecord;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\Leaves\LeaveService;
use App\Services\Requests\RequestService;
use App\Support\Settings;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
    seedReferenceData();
    $this->manager = Employee::factory()->create();
    $this->employee = Employee::factory()->withShift()->create(['manager_id' => $this->manager->id]);
    $this->service = app(RequestService::class);
});

describe('LeaveService', function () {
    it('counts working days without weekends and holidays', function () {
        PublicHoliday::factory()->create(['date' => '2026-12-08']);

        // Sunday 6 – Saturday 12 December: five work days, one holiday.
        expect(app(LeaveService::class)->countDays($this->employee, CarbonImmutable::parse('2026-12-06'), CarbonImmutable::parse('2026-12-12')))->toBe(4.0)
            ->and(app(LeaveService::class)->countDays($this->employee, CarbonImmutable::parse('2026-12-06'), CarbonImmutable::parse('2026-12-06'), halfDay: true))->toBe(0.5);
    });

    it('skips every day of a holiday that lasts several days', function () {
        PublicHoliday::factory()->create(['date' => '2026-12-07', 'end_date' => '2026-12-09']);

        // Sunday 6 – Saturday 12 December: five work days, three of them holiday.
        expect(app(LeaveService::class)->countDays($this->employee, CarbonImmutable::parse('2026-12-06'), CarbonImmutable::parse('2026-12-12')))->toBe(2.0)
            ->and(PublicHoliday::isHoliday('2026-12-08'))->toBeTrue()
            ->and(PublicHoliday::isHoliday('2026-12-10'))->toBeFalse();
    });

    it('gives an employee hired during the year only the part of the yearly days left', function () {
        $annual = LeaveType::query()->where('code', LeaveType::Annual)->sole();
        $leaves = app(LeaveService::class);

        // Hired on 2 July 2026: 183 of 365 days left, 21 × 183 / 365 = 10.5.
        $midYear = Employee::factory()->create(['hire_date' => '2026-07-02']);

        expect($leaves->balance($midYear, $annual, 2026)->total_days)->toEqual(10.5)
            ->and($leaves->entitledDays($midYear, $annual, 2027))->toEqual(21.0)
            ->and($leaves->entitledDays($midYear, $annual, 2025))->toEqual(0.0)
            ->and($leaves->entitledDays(Employee::factory()->create(['hire_date' => null]), $annual, 2026))->toEqual(21.0);
    });

    it('opens the next leave year once, with the carry-over', function () {
        $annual = LeaveType::query()->where('code', LeaveType::Annual)->sole();
        $leaves = app(LeaveService::class);
        $leaves->balance($this->employee, $annual, 2026)->update(['used_days' => 15]);

        expect($leaves->currentLeaveYear())->toBe(2026)
            ->and($leaves->canRenewLeaveYear())->toBeFalse();
        expect(fn () => $leaves->renewLeaveYear())->toThrow(DomainException::class);

        Settings::set(['leave_year' => 2026]);
        $this->travelTo(CarbonImmutable::parse('2027-01-03 09:00:00', 'Africa/Cairo'));
        $result = $leaves->renewLeaveYear(maxCarryOverDays: 4);

        expect($result['year'])->toBe(2027)
            ->and($leaves->currentLeaveYear())->toBe(2027)
            ->and($leaves->balance($this->employee, $annual, 2027))
            ->total_days->toEqual(21)
            ->carried_over_days->toEqual(4)
            ->and($leaves->canRenewLeaveYear())->toBeFalse();
    });

    it('creates a missing balance from the yearly days', function () {
        $annual = LeaveType::query()->where('code', LeaveType::Annual)->sole();

        expect(app(LeaveService::class)->balance($this->employee, $annual, 2026))
            ->total_days->toEqual(21)
            ->available_days->toEqual(21);
    });
});

describe('RequestService', function () {
    it('walks a leave through the manager and HR, then books the days', function () {
        $request = $this->service->submit($this->employee, RequestType::Leave, [
            'leave_type' => 'annual', 'from_date' => '2026-12-06', 'to_date' => '2026-12-07',
        ]);
        $manager = dashboardUser(User::RoleManager, ['employee_id' => $this->manager->id]);
        $hr = dashboardUser(User::RoleHr);

        expect($request->current_step)->toBe(RequestStepName::Manager)
            ->and($this->service->canAct(dashboardUser(User::RoleFinance), $request))->toBeFalse();

        $request = $this->service->approve($request, $manager, 'OK');
        expect($request->current_step)->toBe(RequestStepName::Hr)
            ->and($request->status)->toBe(RequestStatus::Pending);

        $request = $this->service->approve($request, $hr);
        $annual = LeaveType::query()->where('code', LeaveType::Annual)->sole();

        expect($request->status)->toBe(RequestStatus::Approved)
            ->and(LeaveBalance::query()->where('employee_id', $this->employee->id)->where('leave_type_id', $annual->id)->sole()->booked_days)->toEqual(2)
            ->and(AttendanceRecord::query()->where('employee_id', $this->employee->id)->pluck('status')->unique()->all())->toBe([AttendanceStatus::OnLeave]);
    });

    it('stops at the first rejection and skips the remaining steps', function () {
        $request = $this->service->submit($this->employee, RequestType::Advance, ['amount' => 2000, 'installments' => 3, 'reason' => 'x', 'agree' => true]);

        $request = $this->service->reject($request, dashboardUser(User::RoleHr), 'No budget');

        expect($request->status)->toBe(RequestStatus::Rejected)
            ->and($request->steps()->pluck('status')->all())->toBe([StepStatus::Rejected, StepStatus::Skipped])
            ->and(Loan::query()->count())->toBe(0);
    });

    it('creates the loan when an advance is finally approved', function () {
        $request = $this->service->submit($this->employee, RequestType::Advance, ['amount' => 3000, 'installments' => 3, 'reason' => 'x', 'agree' => true]);
        $admin = dashboardUser();

        $this->service->approve($request, $admin);
        $this->service->approve($request->fresh(), $admin);

        expect(Loan::query()->where('employee_id', $this->employee->id)->sole())
            ->amount->toEqual(3000)
            ->start_month->toDateString()->toBe('2027-01-01');
    });

    it('deducts an approved unpaid leave from the salary', function () {
        $this->employee->update(['manager_id' => null]);
        $request = $this->service->submit($this->employee, RequestType::Leave, ['leave_type' => 'unpaid', 'from_date' => '2026-12-06', 'to_date' => '2026-12-06']);

        $this->service->approve($request, dashboardUser());

        expect(Deduction::query()->sole())
            ->category->toBe(DeductionCategory::UnpaidLeave)
            ->amount->toEqual(round(10000 / 30, 2));
    });

    it('fixes the attendance record when a punch correction is approved', function () {
        $this->employee->update(['manager_id' => null]);
        AttendanceRecord::factory()->for($this->employee)->create(['date' => '2026-12-01', 'shift_id' => $this->employee->shift_id, 'check_in_at' => null, 'status' => AttendanceStatus::Absent]);
        $request = $this->service->submit($this->employee, RequestType::Correction, ['date' => '2026-12-01', 'missing_punch' => 'check_in', 'actual_time' => '09:00', 'reason' => 'forgot']);

        $this->service->approve($request, dashboardUser());

        expect(AttendanceRecord::query()->where('employee_id', $this->employee->id)->sole())
            ->check_in_method->toBe(AttendanceMethod::Correction)
            ->status->toBe(AttendanceStatus::Regular)
            ->notes->toBe(__('backoffice.attendance.corrected_by_request', ['id' => $request->id], 'ar'));
    });

    it('refuses a decision by a user who cannot act', function () {
        $request = $this->service->submit($this->employee, RequestType::Complaint, ['kind' => 'complaint', 'title' => 't', 'details' => 'd']);

        $this->service->approve($request, dashboardUser(User::RoleFinance));
    })->throws(RuntimeException::class);

    it('lets the employee cancel only a pending request', function () {
        $request = $this->service->submit($this->employee, RequestType::Complaint, ['kind' => 'complaint', 'title' => 't', 'details' => 'd']);

        expect($this->service->cancel($request)->status)->toBe(RequestStatus::Cancelled)
            ->and($request->steps()->where('status', StepStatus::Pending)->exists())->toBeFalse();
    });
});
