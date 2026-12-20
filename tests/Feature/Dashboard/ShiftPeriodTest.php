<?php

use App\Enums\ShiftPeriod;
use App\Filament\Resources\ShiftResource\Pages\ManageShifts;
use App\Models\Shift;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(dashboardUser(User::RoleSuperAdmin));
});

it('creates an evening work schedule', function () {
    Livewire::test(ManageShifts::class)
        ->callAction('create', [
            'name' => 'دوام مسائي',
            'period' => ShiftPeriod::Evening->value,
            'start_time' => '14:00',
            'end_time' => '22:00',
            'grace_minutes' => 0,
            'work_days' => [0, 1, 2, 3, 4],
        ])
        ->assertHasNoActionErrors();

    expect(Shift::query()->where('name', 'دوام مسائي')->sole()->period)->toBe(ShiftPeriod::Evening);
});

it('suggests the period from the start time', function (string $time, ShiftPeriod $period) {
    expect(ShiftPeriod::fromStartTime($time))->toBe($period);
})->with([
    ['08:00', ShiftPeriod::Morning],
    ['11:59', ShiftPeriod::Morning],
    ['12:00', ShiftPeriod::Evening],
    ['16:30', ShiftPeriod::Evening],
]);

it('lists shifts by start time, earliest first, and flips only between earliest and latest', function () {
    $evening = Shift::factory()->create(['start_time' => '17:00:00', 'end_time' => '23:00:00']);
    $morning = Shift::factory()->create(['start_time' => '08:00:00', 'end_time' => '16:00:00']);

    Livewire::test(ManageShifts::class)
        ->assertCanSeeTableRecords([$morning, $evening], inOrder: true)
        ->call('sortTable', 'start_time')
        ->assertCanSeeTableRecords([$evening, $morning], inOrder: true)
        ->call('sortTable', 'start_time')
        ->assertSet('tableSortColumn', 'start_time')
        ->assertCanSeeTableRecords([$morning, $evening], inOrder: true);
});
