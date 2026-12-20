<?php

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\AttendanceRecordResource\Pages\ManageAttendanceRecords;
use App\Filament\Resources\AttendanceSiteResource\Pages\CreateAttendanceSite;
use App\Filament\Resources\AttendanceSiteResource\Pages\EditAttendanceSite;
use App\Filament\Resources\EmployeeResource\Pages\CreateEmployee;
use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Services\Companies\CompanyAdminAccountService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * @return array<string, mixed>
 */
function newCompanyForm(array $overrides = []): array
{
    return [
        'name_ar' => 'شركة النيل',
        'name_en' => 'Nile Co',
        'timezone' => 'Africa/Cairo',
        'latitude' => 30.0444,
        'longitude' => 31.2357,
        'radius_meters' => 20,
        ...$overrides,
    ];
}

function companyAdmin(AttendanceSite $company): User
{
    dashboardUser(User::RoleSuperAdmin);

    return app(CompanyAdminAccountService::class)->sync($company, 'nile.admin', 'Welcome2026');
}

describe('creating the account from the company form', function () {
    beforeEach(function () {
        $this->actingAs(dashboardUser(User::RoleSuperAdmin));
    });

    it('creates the company admin account with the username and password given', function () {
        Livewire::test(CreateAttendanceSite::class)
            ->fillForm(newCompanyForm(['admin_username' => 'Nile.Admin', 'admin_password' => 'Welcome2026']))
            ->call('create')
            ->assertHasNoFormErrors();

        $company = AttendanceSite::query()->where('name_en', 'Nile Co')->sole();
        $account = $company->adminUser;

        expect($account)->not->toBeNull()
            ->and($account->username)->toBe('nile.admin')
            ->and($account->email)->toBeNull()
            ->and($account->name)->toBe('شركة النيل')
            ->and($account->hasRole(User::RoleCompanyAdmin))->toBeTrue()
            ->and(Hash::check('Welcome2026', $account->password))->toBeTrue();
    });

    it('creates a company without an account when no username is given', function () {
        Livewire::test(CreateAttendanceSite::class)
            ->fillForm(newCompanyForm())
            ->call('create')
            ->assertHasNoFormErrors();

        expect(User::query()->whereNotNull('attendance_site_id')->exists())->toBeFalse();
    });

    it('needs a strong password and a unique username for a new account', function () {
        User::factory()->create(['username' => 'taken']);

        Livewire::test(CreateAttendanceSite::class)
            ->fillForm(newCompanyForm(['admin_username' => 'taken', 'admin_password' => 'weak']))
            ->call('create')
            ->assertHasFormErrors(['admin_username' => 'unique', 'admin_password']);

        Livewire::test(CreateAttendanceSite::class)
            ->fillForm(newCompanyForm(['admin_username' => 'nile.admin']))
            ->call('create')
            ->assertHasFormErrors(['admin_password' => 'required']);
    });

    it('shows the username on edit and keeps the password when it is left empty', function () {
        $company = AttendanceSite::factory()->create();
        $account = app(CompanyAdminAccountService::class)->sync($company, 'nile.admin', 'Welcome2026');

        Livewire::test(EditAttendanceSite::class, ['record' => $company->getRouteKey()])
            ->assertFormSet(['admin_username' => 'nile.admin', 'admin_password' => null])
            ->fillForm(['admin_username' => 'nile.manager'])
            ->call('save')
            ->assertHasNoFormErrors();

        $account->refresh();

        expect($account->username)->toBe('nile.manager')
            ->and(Hash::check('Welcome2026', $account->password))->toBeTrue();
    });

    it('hides the account fields from users who cannot create dashboard users', function () {
        $this->actingAs(dashboardUser(User::RoleHr));

        Livewire::test(CreateAttendanceSite::class)
            ->assertFormFieldIsHidden('admin_username');
    });
});

describe('signing in', function () {
    it('signs in with the username', function () {
        $company = AttendanceSite::factory()->create();
        $account = companyAdmin($company);
        Auth::logout();

        Livewire::test(Login::class)
            ->fillForm(['email' => ' Nile.Admin ', 'password' => 'Welcome2026'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        expect(Auth::id())->toBe($account->id);
    });

    it('still signs in with an email', function () {
        $user = dashboardUser(User::RoleHr, ['email' => 'hr@whiba.test', 'password' => 'Welcome2026']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'hr@whiba.test', 'password' => 'Welcome2026'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        expect(Auth::id())->toBe($user->id);
    });
});

describe('a company admin', function () {
    beforeEach(function () {
        $this->company = AttendanceSite::factory()->create();
        $this->otherCompany = AttendanceSite::factory()->create();
        $this->ours = Employee::factory()->withCompany($this->company)->create();
        $this->theirs = Employee::factory()->withCompany($this->otherCompany)->create();
        $this->actingAs(companyAdmin($this->company));
    });

    it('sees only their company\'s employees', function () {
        Livewire::test(ListEmployees::class)
            ->assertCanSeeTableRecords([$this->ours])
            ->assertCanNotSeeTableRecords([$this->theirs]);

        expect(Employee::query()->pluck('id')->all())->toBe([$this->ours->id]);
    });

    it('cannot open an employee of another company', function () {
        Livewire::test(ViewEmployee::class, ['record' => $this->ours->getRouteKey()])->assertOk();

        $this->get(route('filament.admin.resources.employees.view', $this->theirs))->assertNotFound();
        $this->get(route('filament.admin.resources.employees.edit', $this->theirs))->assertNotFound();
    });

    it('sees only their company\'s attendance', function () {
        $ourRecord = AttendanceRecord::factory()->for($this->ours)->create(['date' => now()->toDateString()]);
        $theirRecord = AttendanceRecord::factory()->for($this->theirs)->create(['date' => now()->toDateString()]);

        Livewire::test(ManageAttendanceRecords::class)
            ->assertCanSeeTableRecords([$ourRecord])
            ->assertCanNotSeeTableRecords([$theirRecord]);
    });

    it('adds employees to their own company only', function () {
        Livewire::test(CreateEmployee::class)
            ->assertFormSet(['attendance_site_id' => $this->company->id])
            ->fillForm(newEmployeeForm(['attendance_site_id' => $this->otherCompany->id]))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Employee::withoutGlobalScopes()->where('employee_code', 'EMP-2001')->sole()->attendance_site_id)->toBe($this->company->id);
    });

    it('cannot move an employee to another company', function () {
        $this->ours->update(['attendance_site_id' => $this->otherCompany->id]);

        expect($this->ours->refresh()->attendance_site_id)->toBe($this->company->id);
    });

    it('sees only their company in the company list', function () {
        expect(AttendanceSite::query()->pluck('id')->all())->toBe([$this->company->id]);
    });

    it('cannot reach payroll, settings or dashboard users', function () {
        $this->get(route('filament.admin.resources.users.index'))->assertForbidden();
        $this->get(route('filament.admin.resources.payroll-periods.index'))->assertForbidden();
        $this->get(route('filament.admin.resources.attendance-sites.index'))->assertForbidden();
    });

    it('cannot download a document of another company\'s employee', function () {
        Storage::fake(EmployeeDocument::Disk);
        $ourDocument = EmployeeDocument::factory()->for($this->ours)->create();
        $theirDocument = EmployeeDocument::factory()->for($this->theirs)->create();
        Storage::disk(EmployeeDocument::Disk)->put($ourDocument->file, 'ours');
        Storage::disk(EmployeeDocument::Disk)->put($theirDocument->file, 'theirs');

        $this->get(route('dashboard.documents.download', $ourDocument))->assertOk();
        $this->get(route('dashboard.documents.download', $theirDocument))->assertNotFound();
    });

    it('opens the dashboard home page', function () {
        $this->get(route('filament.admin.pages.dashboard'))->assertOk();
    });

    it('leaves other users unlimited', function () {
        $this->actingAs(dashboardUser(User::RoleHr));

        expect(Employee::query()->count())->toBe(2);
    });
});
