<?php

use App\Filament\Resources\AttendanceRecordResource\Pages\ManageAttendanceRecords;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Africa/Cairo'));
    $this->actingAs(dashboardUser(User::RoleHr));
});

it('shows this month up to today, newest day first', function () {
    $employee = Employee::factory()->create();
    $lastMonth = AttendanceRecord::factory()->for($employee)->create(['date' => '2026-11-30']);
    $firstDay = AttendanceRecord::factory()->for($employee)->create(['date' => '2026-12-01']);
    $middle = AttendanceRecord::factory()->for($employee)->create(['date' => '2026-12-10']);
    $today = AttendanceRecord::factory()->for($employee)->create(['date' => '2026-12-20']);

    Livewire::test(ManageAttendanceRecords::class)
        ->assertSet('tableFilters.date_range.from', '2026-12-01')
        ->assertSet('tableFilters.date_range.until', '2026-12-20')
        ->assertCanSeeTableRecords([$today, $middle, $firstDay], inOrder: true)
        ->assertCanNotSeeTableRecords([$lastMonth])
        ->sortTable('date')
        ->assertCanSeeTableRecords([$firstDay, $middle, $today], inOrder: true);
});
