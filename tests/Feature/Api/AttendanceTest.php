<?php

use App\Enums\QrMode;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScan;
use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Services\Attendance\QrCodeService;
use Carbon\CarbonImmutable;

/**
 * Wednesday 2 December 2026, 08:55 in Cairo (06:55 UTC).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 08:55:00', 'Africa/Cairo'));
    $this->site = attendanceSite();
    $this->employee = actingAsEmployee(Employee::factory()->withShift()->withCompany($this->site)->create());
});

function scanBody(AttendanceSite $site, array $overrides = []): array
{
    return [
        'code' => app(QrCodeService::class)->content($site),
        'latitude' => 30.0444,
        'longitude' => 31.2357,
        'accuracy' => 10,
        'is_mocked' => false,
        ...$overrides,
    ];
}

describe('scan', function () {
    it('records the check-in with the server clock', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['client_time' => '2026-12-02T03:00:00+02:00']))
            ->assertOk()
            ->assertJsonPath('data.type', 'check_in')
            ->assertJsonPath('data.early_minutes', 5)
            ->assertJsonPath('data.site.id', $this->site->uuid);

        $record = AttendanceRecord::query()->sole();
        expect($record->check_in_at->toIso8601String())->toBe('2026-12-02T06:55:00+00:00')
            ->and($record->late_minutes)->toBe(0)
            ->and(AttendanceScan::query()->sole()->result)->toBe(AttendanceScan::ResultAccepted);
    });

    it('records lateness after the shift start', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:20:00', 'Africa/Cairo'));

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))
            ->assertOk()
            ->assertJsonPath('data.late_minutes', 20);
    });

    it('records the check-out on the second scan', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-12-02 17:30:00', 'Africa/Cairo'));

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))
            ->assertOk()
            ->assertJsonPath('data.type', 'check_out')
            ->assertJsonPath('data.overtime_minutes', 30);
    });

    it('ignores a repeated scan within a minute', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))->assertOk();
        $this->travel(20)->seconds();

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))
            ->assertOk()
            ->assertJsonPath('data.ignored', true);

        expect(AttendanceRecord::query()->sole()->check_out_at)->toBeNull()
            ->and(AttendanceScan::query()->latest('id')->first()->result)->toBe(AttendanceScan::ResultIgnored);
    });

    it('accepts a valid static code', function () {
        $site = attendanceSite(['qr_mode' => QrMode::Static]);
        $this->employee->update(['attendance_site_id' => $site->id]);

        $this->postJson('/api/v1/attendance/scan', scanBody($site))->assertOk();
    });

    it('rejects a code with a forged signature as invalid_code', function () {
        $payload = json_decode(app(QrCodeService::class)->content($this->site), true);
        $payload['sig'] = str_repeat('0', 64);

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['code' => json_encode($payload)]))
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'invalid_code');

        expect(AttendanceScan::query()->sole()->result)->toBe('invalid_code')
            ->and(AttendanceRecord::query()->count())->toBe(0);
    });

    it('rejects text that is not a site code as invalid_code', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['code' => 'https://example.com']))
            ->assertJsonPath('error_code', 'invalid_code');
    });

    it('rejects a static code after the secret was regenerated', function () {
        $site = attendanceSite(['qr_mode' => QrMode::Static]);
        $code = app(QrCodeService::class)->content($site);
        $site->regenerateSecret();

        $this->postJson('/api/v1/attendance/scan', scanBody($site, ['code' => $code]))
            ->assertJsonPath('error_code', 'invalid_code');
    });

    it('rejects a code older than the allowed age as expired_code', function () {
        $code = app(QrCodeService::class)->content($this->site, CarbonImmutable::now()->subMinutes(6));

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['code' => $code]))
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'expired_code');
    });

    it('rejects a mocked location as fake_location', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['is_mocked' => true]))
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'fake_location');
    });

    it('rejects a weak GPS fix as weak_location', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['accuracy' => 150]))
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'weak_location');
    });

    it('rejects a position outside the radius and returns the distance', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['latitude' => 30.0464]))
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'outside_site')
            ->assertJsonPath('data.distance_meters', 222);

        expect(AttendanceScan::query()->sole())
            ->distance_meters->toBe(222)
            ->site_id->toBe($this->site->id);
    });

    it('returns 403 site_not_allowed for the QR code of another company', function () {
        $this->employee->update(['attendance_site_id' => attendanceSite()->id]);

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'site_not_allowed');
    });

    it('returns 403 site_not_allowed for an employee without a company', function () {
        $this->employee->update(['attendance_site_id' => null]);

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'site_not_allowed');
    });

    it('rejects a third scan after a manual check-out as already_checked_out', function () {
        AttendanceRecord::factory()->for($this->employee)->create([
            'date' => '2026-12-02',
            'check_in_at' => '2026-12-02 06:00:00',
            'check_out_at' => '2026-12-02 06:30:00',
            'check_out_method' => 'manual',
        ]);

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site))
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'already_checked_out');
    });

    it('rejects a missing code with a validation error', function () {
        $this->postJson('/api/v1/attendance/scan', scanBody($this->site, ['code' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code'], 'data.errors');
    });
});

describe('reads', function () {
    it('lists only the company the employee works for', function () {
        attendanceSite();

        $this->getJson('/api/v1/attendance/sites')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->site->uuid);
    });

    it('returns the scan configuration with the shift', function () {
        $this->getJson('/api/v1/attendance/config')
            ->assertOk()
            ->assertJsonPath('data.shift.start_time', '09:00')
            ->assertJsonPath('data.max_code_age_seconds', 300)
            ->assertJsonPath('data.timezone', 'Africa/Cairo');
    });

    it('returns today with the next action', function () {
        $this->getJson('/api/v1/attendance/today')
            ->assertOk()
            ->assertJsonPath('data.today', null)
            ->assertJsonPath('data.next_action', 'check_in');

        $this->postJson('/api/v1/attendance/scan', scanBody($this->site));

        $this->getJson('/api/v1/attendance/today')
            ->assertJsonPath('data.next_action', 'check_out')
            ->assertJsonPath('data.last_record.type', 'check_in');
    });

    it('returns the month with its statistics', function () {
        AttendanceRecord::factory()->for($this->employee)->create([
            'date' => '2026-11-03', 'check_in_at' => '2026-11-03 07:15:00', 'late_minutes' => 15, 'status' => 'late',
        ]);
        AttendanceRecord::factory()->for($this->employee)->create(['date' => '2026-11-04', 'status' => 'absent']);
        AttendanceRecord::factory()->for(Employee::factory())->create(['date' => '2026-11-03']);

        $this->getJson('/api/v1/attendance/month?month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.stats.attendance_days', 1)
            ->assertJsonPath('data.stats.late_minutes', 15)
            ->assertJsonPath('data.stats.absent_days', 1)
            ->assertJsonCount(2, 'data.days');
    });

    it('rejects a badly formatted month', function () {
        $this->getJson('/api/v1/attendance/month?month=11-2026')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month'], 'data.errors');
    });
});
