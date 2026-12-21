<?php

use App\Filament\Resources\LeaveTypeResource;
use App\Filament\Resources\LeaveTypeResource\Pages\ManageLeaveTypes;
use App\Filament\Resources\PublicHolidayResource\Pages\ManagePublicHolidays;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\Leaves\LeaveService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Livewire\Livewire;

/**
 * The GET routes of the admin panel, with a record id filled in from the seeded data.
 *
 * @return array<string, string>
 */
function adminPageUrls(): array
{
    $urls = [];

    foreach (Filament::getPanel('admin')->getResources() as $resource) {
        foreach ($resource::getPages() as $name => $page) {
            $parameters = [];

            if (str_contains($page->getPage()::getRoutePath(), '{record}') || in_array($name, ['view', 'edit'], true)) {
                $record = $resource::getModel()::query()->first();

                if (! $record) {
                    continue;
                }

                $parameters = ['record' => $record];
            }

            $urls[class_basename($resource).'.'.$name] = $resource::getUrl($name, $parameters);
        }
    }

    foreach (Filament::getPanel('admin')->getPages() as $page) {
        $urls[class_basename($page)] = $page::getUrl();
    }

    return $urls;
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
});

it('renders every dashboard page with the demo data for a super admin', function () {
    $this->seed(DatabaseSeeder::class);
    $this->actingAs(User::query()->where('email', 'admin@whiba.test')->sole());

    $urls = adminPageUrls();
    expect(count($urls))->toBeGreaterThan(30);

    foreach (['ar', 'en'] as $locale) {
        foreach ($urls as $name => $url) {
            $status = $this->withSession(['locale' => $locale])->get($url)->getStatusCode();

            expect($status)->toBe(200, "{$name} ({$locale}) returned {$status}");
        }
    }
});

it('redirects guests to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('refuses an inactive dashboard user', function () {
    $this->actingAs(User::factory()->inactive()->create())->get('/admin')->assertForbidden();
});

it('hides finance pages from the HR role and HR pages from the finance role', function () {
    $hr = dashboardUser(User::RoleHr);
    $finance = dashboardUser(User::RoleFinance);

    $this->actingAs($hr)->get('/admin/employees')->assertOk();
    $this->actingAs($hr)->get('/admin/roles')->assertForbidden();

    $this->actingAs($finance)->get('/admin/payroll-periods')->assertOk();
    $this->actingAs($finance)->get('/admin/settings')->assertForbidden();
});

it('shows leave types and public holidays as two tabs of one sidebar entry', function () {
    $this->actingAs(dashboardUser());

    foreach (['/admin/leave-types', '/admin/public-holidays'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee(__('Leaves'))
            ->assertSee(__('Public holidays'))
            ->assertSee(url('admin/leave-types'), false)
            ->assertSee(url('admin/public-holidays'), false)
            ->assertSeeInOrder(['fi-tabs', 'fi-header'], false);
    }

    $this->get('/admin/leave-calendar')->assertNotFound();
});

it('saves a one-day holiday without an end date and shows - in the To column', function () {
    $this->actingAs(dashboardUser());

    Livewire::test(ManagePublicHolidays::class)
        ->callAction('create', ['name_ar' => 'عيد', 'name_en' => 'Eid', 'date' => '2026-12-20', 'end_date' => '2026-12-22'])
        ->assertHasNoActionErrors()
        ->callAction('create', ['name_ar' => 'يوم', 'name_en' => 'Day', 'date' => '2026-12-25', 'end_date' => '2026-12-25', 'is_paid' => false])
        ->assertHasNoActionErrors()
        ->callAction('create', ['name_ar' => 'خطأ', 'name_en' => 'Wrong', 'date' => '2026-12-25', 'end_date' => '2026-12-24'])
        ->assertHasActionErrors(['end_date']);

    expect(PublicHoliday::query()->where('name_en', 'Eid')->sole()->daysCount())->toBe(3)
        ->and(PublicHoliday::query()->where('name_en', 'Day')->sole()->end_date)->toBeNull()
        ->and(PublicHoliday::query()->where('name_en', 'Day')->sole()->is_paid)->toBeFalse()
        ->and(PublicHoliday::query()->where('name_en', 'Eid')->sole()->is_paid)->toBeTrue();
});

it('marks the tab of the page itself active, whatever route renders it (a dialog opens through a Livewire update)', function () {
    $this->actingAs(dashboardUser());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::getPanel('admin')->boot();

    $activeTab = fn (string $page): string => str((string) FilamentView::renderHook(PanelsRenderHook::PAGE_START, scopes: [$page]))
        ->after('fi-active')->before('</a>')->toString();

    expect($activeTab(ManagePublicHolidays::class))->toContain(__('Public holidays'))->not->toContain(__('Leaves'))
        ->and($activeTab(ManageLeaveTypes::class))->toContain(__('Leaves'))->not->toContain(__('Public holidays'));
});

it('refuses to renew the yearly leaves before the year ends, then renews them', function () {
    $this->actingAs(dashboardUser());
    seedReferenceData();
    $employee = Employee::factory()->create();

    Livewire::test(ManageLeaveTypes::class)
        ->assertSee(LeaveTypeResource::leaveYearHint())
        ->mountAction('renew_leave_year')
        ->assertActionNotMounted('renew_leave_year')
        ->assertNotified(__('You are still in :year', ['year' => 2026]));

    expect(LeaveBalance::query()->where('year', 2027)->exists())->toBeFalse();

    Settings::set(['leave_year' => 2026]);
    $this->travelTo(CarbonImmutable::parse('2027-01-03 09:00:00', 'Africa/Cairo'));

    Livewire::test(ManageLeaveTypes::class)
        ->callAction('renew_leave_year', ['carry' => 0])
        ->assertHasNoActionErrors()
        ->assertNotified(__('Yearly leaves renewed for :year', ['year' => 2027]));

    expect(LeaveBalance::query()->where('employee_id', $employee->id)->where('year', 2027)->count())->toBeGreaterThan(0)
        ->and(app(LeaveService::class)->currentLeaveYear())->toBe(2027);
});

it('makes the code of a new leave type and gives it a balance only when it has yearly days', function () {
    $this->actingAs(dashboardUser());
    seedReferenceData();

    Livewire::test(ManageLeaveTypes::class)
        ->callAction('create', ['name_ar' => 'زواج', 'name_en' => 'Marriage leave', 'yearly_days' => 3, 'min_notice_days' => 0, 'is_paid' => true, 'is_active' => true])
        ->assertHasNoActionErrors()
        ->callAction('create', ['name_ar' => 'بدون مرتب', 'name_en' => 'Annual', 'yearly_days' => 0, 'min_notice_days' => 0, 'is_paid' => false, 'is_active' => true])
        ->assertHasNoActionErrors();

    // The code is made from the English name, numbered when already taken (by the seeded "annual").
    expect(LeaveType::query()->where('code', 'marriage_leave')->sole()->has_balance)->toBeTrue()
        ->and(LeaveType::query()->where('code', 'annual_2')->sole()->has_balance)->toBeFalse();
});
