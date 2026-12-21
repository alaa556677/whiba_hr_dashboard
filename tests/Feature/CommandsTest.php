<?php

use App\Enums\AttendanceStatus;
use App\Enums\PayrollStatus;
use App\Models\AttendanceRecord;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeNotification;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\PenaltyRule;
use App\Models\PublicHoliday;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Wednesday 2 December 2026 in Cairo; "yesterday" is Tuesday 1 December, a work day.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 00:30:00', 'Africa/Cairo'));
    seedReferenceData();
});

describe('attendance:close-day', function () {
    it('closes yesterday: absences, missing check-outs and lateness', function () {
        $absent = Employee::factory()->withShift()->create();
        $noCheckout = Employee::factory()->withShift()->create();
        $late = Employee::factory()->withShift()->create();

        AttendanceRecord::factory()->for($noCheckout)->create([
            'date' => '2026-12-01', 'shift_id' => $noCheckout->shift_id, 'check_in_at' => '2026-12-01 07:00:00', 'status' => AttendanceStatus::Regular,
        ]);
        AttendanceRecord::factory()->for($late)->create([
            'date' => '2026-12-01', 'shift_id' => $late->shift_id, 'check_in_at' => '2026-12-01 07:20:00', 'check_out_at' => '2026-12-01 15:00:00',
            'late_minutes' => 20, 'status' => AttendanceStatus::Late,
        ]);

        $this->artisan('attendance:close-day')
            ->expectsOutputToContain('Closed 2026-12-01')
            ->assertSuccessful();

        expect(AttendanceRecord::query()->where('employee_id', $absent->id)->sole()->status)->toBe(AttendanceStatus::Absent)
            ->and(AttendanceRecord::query()->whereNull('closed_at')->count())->toBe(0)
            ->and(Deduction::query()->where('employee_id', $absent->id)->sole()->penaltyRule->code)->toBe(PenaltyRule::Absence)
            ->and(Deduction::query()->where('employee_id', $noCheckout->id)->sole()->penaltyRule->code)->toBe(PenaltyRule::NoCheckout)
            ->and(Deduction::query()->where('employee_id', $late->id)->exists())->toBeFalse()
            ->and(EmployeeNotification::query()->where('employee_id', $late->id)->where('data->type', 'late_allowance_left')->exists())->toBeTrue();
    });

    it('is idempotent', function () {
        Employee::factory()->withShift()->create();

        $this->artisan('attendance:close-day', ['date' => '2026-12-01'])->assertSuccessful();
        $this->artisan('attendance:close-day', ['date' => '2026-12-01'])->assertSuccessful();

        expect(Deduction::query()->count())->toBe(1);
    });

    it('marks a weekend and a public holiday instead of an absence', function () {
        $employee = Employee::factory()->withShift()->create();
        PublicHoliday::factory()->create(['date' => '2026-11-30']);

        $this->artisan('attendance:close-day', ['date' => '2026-11-27'])->assertSuccessful();
        $this->artisan('attendance:close-day', ['date' => '2026-11-30'])->assertSuccessful();

        expect(AttendanceRecord::query()->where('employee_id', $employee->id)->orderBy('date')->pluck('status')->all())
            ->toBe([AttendanceStatus::Weekend, AttendanceStatus::Holiday])
            ->and(Deduction::query()->count())->toBe(0);
    });

    it('deducts one day for an unpaid holiday on a work day only, once', function () {
        $employee = Employee::factory()->withShift()->create(['basic_salary' => 9000]);
        PublicHoliday::factory()->create(['date' => '2026-11-27', 'end_date' => '2026-11-30', 'is_paid' => false]);

        foreach (['2026-11-27', '2026-11-30', '2026-11-30'] as $date) {
            $this->artisan('attendance:close-day', ['date' => $date])->assertSuccessful();
        }

        $deduction = Deduction::query()->sole();

        expect($deduction->employee_id)->toBe($employee->id)
            ->and($deduction->date->toDateString())->toBe('2026-11-30')
            ->and((float) $deduction->days)->toBe(1.0)
            ->and((float) $deduction->amount)->toBeGreaterThan(0.0);
    });
});

describe('documents:expiry-alerts', function () {
    it('alerts once per document expiring within the window', function () {
        $soon = EmployeeDocument::factory()->create(['expires_at' => '2026-12-20']);
        EmployeeDocument::factory()->create(['expires_at' => '2027-06-01']);
        EmployeeDocument::factory()->create(['expires_at' => '2026-11-01']);

        $this->artisan('documents:expiry-alerts')->expectsOutputToContain('1 expiry alerts sent')->assertSuccessful();
        $this->artisan('documents:expiry-alerts')->expectsOutputToContain('0 expiry alerts sent')->assertSuccessful();

        expect($soon->fresh()->expiry_alerted_at)->not->toBeNull()
            ->and(EmployeeNotification::query()->where('employee_id', $soon->employee_id)->count())->toBe(1);
    });
});

describe('holidays:upcoming-alerts', function () {
    it('broadcasts a holiday three days before it', function () {
        PublicHoliday::factory()->create(['date' => '2026-12-05', 'name_en' => 'Test day']);
        PublicHoliday::factory()->create(['date' => '2026-12-10']);

        $this->artisan('holidays:upcoming-alerts')->expectsOutputToContain('1 holiday alerts sent')->assertSuccessful();

        expect(EmployeeNotification::query()->whereNull('employee_id')->sole()->body_en)->toContain('Test day');
    });
});

describe('leaves:yearly-reset', function () {
    it('leaves alone a year HR already renewed from the dashboard', function () {
        Settings::set(['leave_year' => 2026]);

        $this->artisan('leaves:yearly-reset')
            ->expectsOutputToContain('already open')
            ->assertSuccessful();
    });

    it('creates the new year balances with a capped carry-over', function () {
        $employee = Employee::factory()->create();
        $annual = LeaveType::query()->where('code', LeaveType::Annual)->sole();
        LeaveBalance::factory()->for($employee)->create(['leave_type_id' => $annual->id, 'year' => 2026, 'total_days' => 21, 'used_days' => 11]);

        $this->artisan('leaves:yearly-reset', ['year' => 2027, '--carry' => 5])->assertSuccessful();

        expect(LeaveBalance::query()->where('employee_id', $employee->id)->where('leave_type_id', $annual->id)->where('year', 2027)->sole())
            ->total_days->toEqual(21)
            ->carried_over_days->toEqual(5);
    });
});

describe('payroll:generate', function () {
    it('generates the payslips of a month', function () {
        Employee::factory()->count(3)->create();

        $this->artisan('payroll:generate', ['year' => 2026, 'month' => 11])
            ->expectsOutputToContain('3 payslips generated')
            ->assertSuccessful();

        expect(PayrollPeriod::query()->sole()->status)->toBe(PayrollStatus::InPreparation);
    });

    it('fails on a locked period', function () {
        PayrollPeriod::factory()->create(['year' => 2026, 'month' => 10, 'status' => PayrollStatus::Paid]);

        $this->artisan('payroll:generate', ['year' => 2026, 'month' => 10])->assertFailed();
    });
});

it('schedules the daily and yearly jobs in Cairo time', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event): array => [str($event->command)->afterLast('artisan')->trim("'\" ")->toString() => $event]);

    expect($events->keys()->all())->toContain('attendance:close-day', 'documents:expiry-alerts', 'holidays:upcoming-alerts', 'leaves:yearly-reset')
        ->and($events['attendance:close-day']->expression)->toBe('30 0 * * *')
        ->and($events['attendance:close-day']->timezone)->toBe('Africa/Cairo')
        ->and($events['leaves:yearly-reset']->expression)->toBe('10 0 1 1 *');
});
