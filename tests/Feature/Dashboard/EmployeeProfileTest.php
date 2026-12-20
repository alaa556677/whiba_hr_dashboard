<?php

use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(dashboardUser(User::RoleHr));
});

it('hides the salary section until the admin confirms their own password', function () {
    $employee = Employee::factory()->create(['basic_salary' => 12345, 'insured_wage' => 6789, 'bank_name' => 'Banque Misr']);

    Livewire::test(ViewEmployee::class, ['record' => $employee->getRouteKey()])
        ->assertDontSee(['12,345.00', '6,789.00', 'Banque Misr'])
        ->callInfolistAction('salary', 'toggle_salary', ['password' => 'wrong-password'])
        ->assertHasInfolistActionErrors(['password'])
        ->assertDontSee('12,345.00')
        ->callInfolistAction('salary', 'toggle_salary', ['password' => 'password'])
        ->assertHasNoInfolistActionErrors()
        ->assertSee(['12,345.00', '6,789.00', 'Banque Misr'])
        ->callInfolistAction('salary', 'toggle_salary')
        ->assertDontSee('12,345.00')
        ->mountInfolistAction('salary', 'toggle_salary')
        ->assertInfolistActionMounted('salary', 'toggle_salary')
        ->callMountedInfolistAction()
        ->assertHasInfolistActionErrors(['password'])
        ->assertDontSee('12,345.00')
        ->setInfolistActionData(['password' => 'password'])
        ->callMountedInfolistAction()
        ->assertSee('12,345.00');
});

it('does not let the browser reveal the salary without the password', function () {
    $employee = Employee::factory()->create();

    Livewire::test(ViewEmployee::class, ['record' => $employee->getRouteKey()])
        ->set('isSalaryRevealed', true);
})->throws(CannotUpdateLockedPropertyException::class);

it('shows the app password the admin set only after the admin confirms their own password', function () {
    $employee = Employee::factory()->create();
    $employee->forceFill(['password' => 'Secret2026'])->save();

    expect(Hash::check('Secret2026', $employee->fresh()->password))->toBeTrue();

    Livewire::test(ViewEmployee::class, ['record' => $employee->getRouteKey()])
        ->assertDontSee('Secret2026')
        ->callInfolistAction('password_encrypted', 'toggle_password', ['password' => 'wrong-password'])
        ->assertHasInfolistActionErrors(['password'])
        ->assertDontSee('Secret2026')
        ->callInfolistAction('password_encrypted', 'toggle_password', ['password' => 'password'])
        ->assertSee('Secret2026')
        ->assertDontSee('12,345.00')
        ->callInfolistAction('password_encrypted', 'toggle_password')
        ->assertDontSee('Secret2026');
});

it('keeps no readable copy of a password that was already hashed', function () {
    $employee = Employee::factory()->create();

    expect($employee->readablePassword())->toBeNull();
});

it('asks for the password on every show and hides at once with no dialog', function () {
    $employee = Employee::factory()->create(['basic_salary' => 12345]);
    $employee->forceFill(['password' => 'Secret2026'])->save();

    Livewire::test(ViewEmployee::class, ['record' => $employee->getRouteKey()])
        ->assertInfolistActionHasLabel('salary', 'toggle_salary', __('Show'))
        ->assertInfolistActionHasIcon('password_encrypted', 'toggle_password', 'heroicon-o-eye')
        ->callInfolistAction('salary', 'toggle_salary', ['password' => 'password'])
        ->assertInfolistActionHasLabel('salary', 'toggle_salary', __('Hide'))
        ->mountInfolistAction('password_encrypted', 'toggle_password')
        ->assertInfolistActionMounted('password_encrypted', 'toggle_password')
        ->setInfolistActionData(['password' => 'password'])
        ->callMountedInfolistAction()
        ->assertSee('Secret2026')
        ->assertInfolistActionHasIcon('password_encrypted', 'toggle_password', 'heroicon-o-eye-slash')
        ->mountInfolistAction('password_encrypted', 'toggle_password')
        ->assertInfolistActionNotMounted('password_encrypted', 'toggle_password')
        ->assertDontSee('Secret2026')
        ->mountInfolistAction('salary', 'toggle_salary')
        ->assertInfolistActionNotMounted('salary', 'toggle_salary')
        ->assertDontSee('12,345.00')
        ->assertInfolistActionHasLabel('salary', 'toggle_salary', __('Show'));
});

it('deletes the account from the profile after a confirmation and logs the employee out', function () {
    $this->actingAs(dashboardUser());
    $employee = Employee::factory()->create();
    $employee->createToken('phone');

    Livewire::test(ViewEmployee::class, ['record' => $employee->getRouteKey()])
        ->assertActionDoesNotExist('reset_password')
        ->mountAction('delete')
        ->assertActionMounted('delete')
        ->callMountedAction()
        ->assertRedirect(EmployeeResource::getUrl('index'));

    expect($employee->fresh()->trashed())->toBeTrue()
        ->and($employee->tokens()->count())->toBe(0);
});

it('deletes the account from the employees list', function () {
    $this->actingAs(dashboardUser());
    $employee = Employee::factory()->create();

    Livewire::test(ListEmployees::class)
        ->assertTableActionDoesNotExist('reset_password')
        ->callTableAction('delete', $employee);

    expect($employee->fresh()->trashed())->toBeTrue();
});
