<?php

use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * An active employee with the 9–17 Sunday–Thursday shift, authenticated for the API.
 */
function actingAsEmployee(?Employee $employee = null): Employee
{
    $employee ??= Employee::factory()->create(['shift_id' => Shift::factory()->create()->id]);
    Sanctum::actingAs($employee);

    return $employee;
}

/**
 * A dashboard user with one of the default roles (permissions seeded).
 */
function dashboardUser(string $role = User::RoleSuperAdmin, array $attributes = []): User
{
    (new RoleAndPermissionSeeder)->run();

    $user = User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}

function seedReferenceData(): void
{
    (new ReferenceDataSeeder)->run();
}

/**
 * A site at the Cairo test coordinates with a 50 m radius.
 */
function attendanceSite(array $attributes = []): AttendanceSite
{
    return AttendanceSite::factory()->create($attributes);
}

/**
 * A valid "add employee" wizard form, with any field overridden.
 *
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
