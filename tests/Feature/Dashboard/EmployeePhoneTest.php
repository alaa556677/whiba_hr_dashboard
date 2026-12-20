<?php

use App\Filament\Resources\EmployeeResource\Pages\CreateEmployee;
use App\Filament\Resources\EmployeeResource\Pages\EditEmployee;
use App\Models\Employee;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(dashboardUser(User::RoleHr));
});

it('saves a new employee phone with the Egyptian code by default', function () {
    Livewire::test(CreateEmployee::class)
        ->assertFormSet(['phone_country' => 'EG'])
        ->fillForm(newEmployeeForm(['phone' => '01093203745']))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Employee::query()->where('employee_code', 'EMP-2001')->sole()->phone)->toBe('+201093203745');
});

it('saves the number with the country chosen from the list', function () {
    Livewire::test(CreateEmployee::class)
        ->set('data.phone_country', 'SA')
        ->assertSeeHtml('<span>+966</span>')
        ->assertFormSet(['phone_country' => 'SA'])
        ->fillForm(newEmployeeForm(['phone' => '0501234567']))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Employee::query()->where('employee_code', 'EMP-2001')->sole()->phone)->toBe('+966501234567');
});

it('shows a stored number as its country and national part when editing', function () {
    $employee = Employee::factory()->withCompany()->create(['phone' => '+966501234567']);

    Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
        ->assertFormSet(['phone_country' => 'SA', 'phone' => '501234567'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->refresh()->phone)->toBe('+966501234567');
});

it('rejects a phone another employee has, however it is written', function () {
    Employee::factory()->create(['phone' => '+201093203745']);

    Livewire::test(CreateEmployee::class)
        ->fillForm(newEmployeeForm(['phone' => '010 9320 3745']))
        ->call('create')
        ->assertHasFormErrors(['phone']);
});
