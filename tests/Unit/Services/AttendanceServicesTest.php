<?php

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\PenaltyAction;
use App\Exceptions\ApiException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSite;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\PenaltyRule;
use App\Models\PublicHoliday;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\ManualPunchService;
use App\Services\Attendance\PenaltyService;
use App\Services\Attendance\QrCodeService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
    seedReferenceData();
});

/**
 * A record of Tuesday 1 December 2026 with Cairo times (UTC+2).
 */
function tuesdayRecord(Employee $employee, ?string $checkIn, ?string $checkOut = null, string $date = '2026-12-01'): AttendanceRecord
{
    $utc = fn (?string $time): ?CarbonImmutable => $time ? CarbonImmutable::parse("{$date} {$time}", 'Africa/Cairo')->utc() : null;

    return app(AttendanceCalculator::class)->recompute(new AttendanceRecord([
        'employee_id' => $employee->id,
        'shift_id' => $employee->shift_id,
        'date' => $date,
        'check_in_at' => $utc($checkIn),
        'check_out_at' => $utc($checkOut),
    ]));
}

describe('AttendanceCalculator', function () {
    it('computes lateness, worked time and overtime against the shift', function () {
        $record = tuesdayRecord(Employee::factory()->withShift()->create(), '09:25', '18:10');

        expect($record)
            ->late_minutes->toBe(25)
            ->worked_minutes->toBe(525)
            ->overtime_minutes->toBe(70)
            ->early_leave_minutes->toBe(0)
            ->status->toBe(AttendanceStatus::Late);
    });

    it('ignores lateness within the grace period', function () {
        $employee = Employee::factory()->withShift()->create();
        $employee->shift->update(['grace_minutes' => 10]);

        expect(tuesdayRecord($employee->fresh(), '09:08', '17:00'))
            ->late_minutes->toBe(0)
            ->status->toBe(AttendanceStatus::Regular);
    });

    it('records early leave', function () {
        expect(tuesdayRecord(Employee::factory()->withShift()->create(), '09:00', '16:15')->early_leave_minutes)->toBe(45);
    });

    it('counts work on a weekend or holiday as overtime', function () {
        $employee = Employee::factory()->withShift()->create();
        PublicHoliday::factory()->create(['date' => '2026-12-01']);

        expect(tuesdayRecord($employee, '10:00', '12:00'))
            ->status->toBe(AttendanceStatus::Holiday)
            ->overtime_minutes->toBe(120)
            ->late_minutes->toBe(0)
            ->and(tuesdayRecord($employee, '10:00', '11:00', '2026-11-28'))
            ->status->toBe(AttendanceStatus::Weekend);
    });
});

describe('ManualPunchService', function () {
    it('stores manual times in the site timezone and appends the note', function () {
        $employee = Employee::factory()->withShift()->create();

        $record = app(ManualPunchService::class)->punch($employee, CarbonImmutable::parse('2026-12-01'), '09:10', '17:00', 'Forgot the phone', dashboardUser());

        expect($record)
            ->check_in_method->toBe(AttendanceMethod::Manual)
            ->late_minutes->toBe(10)
            ->notes->toBe('Forgot the phone')
            ->and($record->check_in_at->toIso8601String())->toBe('2026-12-01T07:10:00+00:00');
    });

    it('moves a check-out before the check-in to the next day (night shift)', function () {
        $record = app(ManualPunchService::class)->punch(Employee::factory()->create(), CarbonImmutable::parse('2026-12-01'), '22:00', '06:00', 'Night', dashboardUser());

        expect($record->worked_minutes)->toBe(480);
    });
});

describe('PenaltyService', function () {
    it('escalates a repeated violation within the window', function () {
        $employee = Employee::factory()->create(['basic_salary' => 9000]);
        $service = app(PenaltyService::class);

        $first = $service->apply($employee, PenaltyRule::Absence, CarbonImmutable::parse('2026-11-02'));
        $second = $service->apply($employee, PenaltyRule::Absence, CarbonImmutable::parse('2026-11-09'));
        $third = $service->apply($employee, PenaltyRule::Absence, CarbonImmutable::parse('2026-11-16'));

        expect([$first->action, $second->action, $third->action])->toBe([PenaltyAction::Day, PenaltyAction::TwoDays, PenaltyAction::ThreeDays])
            ->and((float) $first->amount)->toBe(300.0)
            ->and((float) $third->amount)->toBe(900.0);
    });

    it('starts over after the repeat window', function () {
        $employee = Employee::factory()->create();
        $service = app(PenaltyService::class);

        $service->apply($employee, PenaltyRule::Absence, CarbonImmutable::parse('2026-01-05'));

        expect($service->apply($employee, PenaltyRule::Absence, CarbonImmutable::parse('2026-11-05'))->occurrence)->toBe(1);
    });

    it('applies a rule once per source record', function () {
        $employee = Employee::factory()->create();
        $record = AttendanceRecord::factory()->for($employee)->create(['date' => '2026-12-01']);
        $service = app(PenaltyService::class);

        $service->apply($employee, PenaltyRule::Late, CarbonImmutable::parse('2026-12-01'), $record);

        expect($service->apply($employee, PenaltyRule::Late, CarbonImmutable::parse('2026-12-01'), $record))->toBeNull()
            ->and(Deduction::query()->count())->toBe(1);
    });

    it('does nothing for an inactive rule', function () {
        PenaltyRule::query()->where('code', PenaltyRule::Late)->update(['is_active' => false]);

        expect(app(PenaltyService::class)->apply(Employee::factory()->create(), PenaltyRule::Late, CarbonImmutable::now()))->toBeNull();
    });
});

describe('QrCodeService', function () {
    it('verifies a fresh rotating code and returns its site', function () {
        $site = AttendanceSite::factory()->create();
        $service = app(QrCodeService::class);

        expect($service->verify($service->content($site), 300)['site']->is($site))->toBeTrue();
    });

    it('accepts the time under any of the supported keys', function () {
        $site = AttendanceSite::factory()->create();
        $service = app(QrCodeService::class);
        $time = CarbonImmutable::now()->utc()->format('Y-m-d\TH:i:s\Z');

        $code = json_encode(['site' => $site->uuid, 'timestamp' => $time, 'sig' => $service->sign($site, $time)]);

        expect($service->verify($code, 300)['time']->equalTo(CarbonImmutable::parse($time)))->toBeTrue();
    });

    it('rejects a code of an inactive site', function () {
        $site = AttendanceSite::factory()->create(['is_active' => false]);
        $service = app(QrCodeService::class);

        $service->verify($service->content($site), 300);
    })->throws(ApiException::class);

    it('renders the code as SVG and PNG', function () {
        $service = app(QrCodeService::class);

        expect($service->svg('hello'))->toContain('<svg')
            ->and(substr($service->png('hello'), 1, 3))->toBe('PNG');
    });
});
