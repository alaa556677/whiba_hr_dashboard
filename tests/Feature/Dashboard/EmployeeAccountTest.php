<?php

use App\Filament\Resources\EmployeeResource\Pages\CreateEmployee;
use App\Filament\Resources\EmployeeResource\Pages\EditEmployee;
use App\Models\Employee;
use App\Models\User;
use App\Services\Employees\EmployeeImporter;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(dashboardUser(User::RoleHr));
});

/**
 * @return array<string, mixed>
 */
function newEmployeeForm(array $overrides = []): array
{
    return [
        'first_name' => 'Ahmed',
        'last_name' => 'Mahmoud',
        'phone' => '+201000000009',
        'language' => 'ar',
        'username' => 'Ahmed.M',
        'password' => 'Welcome2026',
        'employee_code' => 'EMP-2001',
        'status' => 'active',
        'hire_date' => '2026-01-01',
        'basic_salary' => 9000,
        'payment_method' => 'bank_transfer',
        'attendance_site_id' => attendanceSite()->id,
        ...$overrides,
    ];
}

it('creates an employee with the username and password the admin chose', function () {
    Livewire::test(CreateEmployee::class)
        ->fillForm(newEmployeeForm())
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $employee = Employee::query()->where('employee_code', 'EMP-2001')->sole();

    expect($employee->company)->not->toBeNull()
        ->and($employee->username)->toBe('ahmed.m')
        ->and(Hash::check('Welcome2026', $employee->password))->toBeTrue();

    $this->postJson('/api/v1/auth/login', ['login' => 'ahmed.m', 'password' => 'Welcome2026', 'device_name' => 'Pixel'])->assertOk();
});

it('hands over custody items while adding the employee', function () {
    Livewire::test(CreateEmployee::class)
        ->fillForm(newEmployeeForm())
        ->set('data.custodyItems', [
            'laptop' => [
                'name_ar' => 'لابتوب',
                'name_en' => 'Laptop',
                'category' => 'other',
                'serial_number' => 'SN-1',
                'received_at' => '2026-01-01',
                'condition' => 'good',
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $employee = Employee::query()->where('employee_code', 'EMP-2001')->sole();

    expect($employee->custodyItems)->toHaveCount(1)
        ->and($employee->custodyItems->first()->name_en)->toBe('Laptop')
        ->and($employee->custodyItems->first()->handed_by)->toBe(auth()->id());
});

it('saves the employee only from the last step of the wizard', function () {
    Livewire::test(CreateEmployee::class)
        ->assertSeeText(__('Save employee'))
        ->assertDontSeeText(__('filament-panels::resources/pages/create-record.form.actions.create_another.label'));
});

it('requires a unique, valid username and a strong password', function () {
    Employee::factory()->create(['username' => 'taken']);

    Livewire::test(CreateEmployee::class)
        ->fillForm(newEmployeeForm(['username' => 'taken', 'password' => '']))
        ->call('create')
        ->assertHasFormErrors(['username' => 'unique', 'password' => 'required']);

    Livewire::test(CreateEmployee::class)
        ->fillForm(newEmployeeForm(['username' => 'أحمد محمود', 'password' => 'weakpassword']))
        ->call('create')
        ->assertHasFormErrors(['username', 'password']);

    expect(Employee::query()->where('employee_code', 'EMP-2001')->exists())->toBeFalse();
});

it('requires a company for a new employee', function () {
    Livewire::test(CreateEmployee::class)
        ->fillForm(newEmployeeForm(['attendance_site_id' => null]))
        ->call('create')
        ->assertHasFormErrors(['attendance_site_id' => 'required']);

    expect(Employee::query()->where('employee_code', 'EMP-2001')->exists())->toBeFalse();
});

it('keeps the password when it is left empty on edit', function () {
    $employee = Employee::factory()->withCompany()->create(['password' => 'Original1']);

    Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
        ->fillForm(['username' => 'new.name', 'password' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->fresh())
        ->username->toBe('new.name')
        ->and(Hash::check('Original1', $employee->fresh()->password))->toBeTrue();
});

it('changes the password on edit and logs the employee out of every device', function () {
    $employee = Employee::factory()->withCompany()->create(['password' => 'Original1']);
    $employee->createToken('Pixel');

    Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
        ->fillForm(['password' => 'Changed2026'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('Changed2026', $employee->fresh()->password))->toBeTrue()
        ->and($employee->tokens()->count())->toBe(0);
});

it('fills the password field with a generated one', function () {
    $password = Livewire::test(CreateEmployee::class)
        ->callFormComponentAction('password', 'generate_password')
        ->get('data.password');

    expect($password)->toMatch('/^(?=.*[A-Z])(?=.*[0-9]).{8,}$/');
});

it('imports usernames and reports one that is already taken', function () {
    Employee::factory()->create(['username' => 'mona']);
    $importer = app(EmployeeImporter::class);

    $importer->collection(collect([
        collect(['employee_code' => 'EMP-3001', 'username' => 'Omar.H', 'first_name' => 'Omar', 'last_name' => 'Hassan', 'phone' => '+201000000031']),
        collect(['employee_code' => 'EMP-3002', 'first_name' => 'Sara', 'last_name' => 'Ali', 'phone' => '+201000000032']),
        collect(['employee_code' => 'EMP-3003', 'username' => 'mona', 'first_name' => 'Mona', 'last_name' => 'Adel', 'phone' => '+201000000033']),
    ]));

    expect($importer->created)->toBe(2)
        ->and($importer->errors)->toHaveCount(1)
        ->and(Employee::query()->where('employee_code', 'EMP-3001')->value('username'))->toBe('omar.h')
        ->and(Employee::query()->where('employee_code', 'EMP-3002')->value('username'))->toBe('emp-3002');
});

it('adds an allowance row from the button next to the allowances label', function () {
    $component = Livewire::test(CreateEmployee::class)
        ->callFormComponentAction('allowances', 'addAllowance')
        ->assertHasNoFormComponentActionErrors();

    expect($component->get('data.allowances'))->toHaveCount(1);
});
