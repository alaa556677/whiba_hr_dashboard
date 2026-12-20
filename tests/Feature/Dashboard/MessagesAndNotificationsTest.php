<?php

use App\Enums\NotificationCategory;
use App\Filament\Resources\EmployeeNotificationResource;
use App\Filament\Resources\EmployeeNotificationResource\Pages\ListEmployeeNotifications;
use App\Models\AttendanceSite;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use App\Models\User;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    Queue::fake();
    $this->actingAs(dashboardUser(User::RoleHr));

    $this->texts = ['category' => NotificationCategory::General->value, 'title_ar' => 'تنبيه', 'title_en' => 'Notice', 'body_ar' => 'نص', 'body_en' => 'Text'];
});

it('sits in the organization group right after work schedules', function () {
    expect(EmployeeNotificationResource::getNavigationGroup())->toBe(__('Organization'))
        ->and(EmployeeNotificationResource::getNavigationSort())->toBe(23)
        ->and(EmployeeNotificationResource::getPluralModelLabel())->toBe(__('Messages & notifications'));
});

it('sends one broadcast notification to all employees', function () {
    Employee::factory()->count(2)->create();

    Livewire::test(ListEmployeeNotifications::class)
        ->callAction('send', ['audience' => 'all', ...$this->texts])
        ->assertHasNoActionErrors();

    expect(EmployeeNotification::query()->count())->toBe(1)
        ->and(EmployeeNotification::query()->first()->employee_id)->toBeNull();
});

it('sends to the active employees of one company only', function () {
    $company = AttendanceSite::factory()->create();
    $inCompany = Employee::factory()->withCompany($company)->count(2)->create();
    Employee::factory()->withCompany($company)->suspended()->create();
    Employee::factory()->withCompany()->create();

    Livewire::test(ListEmployeeNotifications::class)
        ->callAction('send', ['audience' => 'company', 'company_id' => $company->id, ...$this->texts])
        ->assertHasNoActionErrors();

    expect(EmployeeNotification::query()->pluck('employee_id')->sort()->values()->all())
        ->toBe($inCompany->pluck('id')->sort()->values()->all());
});

it('sends to one department of one company only', function () {
    $company = AttendanceSite::factory()->create();
    $sales = Department::factory()->create();
    $finance = Department::factory()->create();
    $target = Employee::factory()->withCompany($company)->create(['department_id' => $sales->id]);
    Employee::factory()->withCompany($company)->create(['department_id' => $finance->id]);
    Employee::factory()->withCompany()->create(['department_id' => $sales->id]);

    Livewire::test(ListEmployeeNotifications::class)
        ->callAction('send', ['audience' => 'department', 'company_id' => $company->id, 'department_id' => $sales->id, ...$this->texts])
        ->assertHasNoActionErrors();

    expect(EmployeeNotification::query()->pluck('employee_id')->all())->toBe([$target->id]);
});

it('requires the company and department for a department audience', function () {
    Livewire::test(ListEmployeeNotifications::class)
        ->callAction('send', ['audience' => 'department', ...$this->texts])
        ->assertHasActionErrors(['company_id' => 'required']);

    expect(EmployeeNotification::query()->count())->toBe(0);
});

it('sends to one employee', function () {
    $employee = Employee::factory()->create();
    Employee::factory()->create();

    Livewire::test(ListEmployeeNotifications::class)
        ->callAction('send', ['audience' => 'employee', 'employee_id' => $employee->id, ...$this->texts])
        ->assertHasNoActionErrors();

    expect(EmployeeNotification::query()->pluck('employee_id')->all())->toBe([$employee->id]);
});

it('opens a WhatsApp chat with the employee and the message', function () {
    $employee = Employee::factory()->create(['phone' => '+201012345678']);

    Livewire::test(ListEmployeeNotifications::class)
        ->callAction('whatsapp', ['employee_id' => $employee->id, 'message' => 'أهلاً يا أحمد'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('WhatsApp chat with :name is ready', ['name' => $employee->full_name]));

    expect(EmployeeNotification::query()->count())->toBe(0);
});

it('does not open WhatsApp for an employee with no phone number', function () {
    $employee = Employee::factory()->create(['phone' => null]);

    Livewire::test(ListEmployeeNotifications::class)
        ->callAction('whatsapp', ['employee_id' => $employee->id, 'message' => 'Hello'])
        ->assertNotified(__('This employee has no phone number'));
});

it('turns phone numbers into WhatsApp links', function (?string $phone, ?string $number) {
    expect(WhatsApp::internationalNumber($phone))->toBe($number);
})->with([
    'international with plus' => ['+20 101 234 5678', '201012345678'],
    'international with 00' => ['00201012345678', '201012345678'],
    'local Egyptian number' => ['01012345678', '201012345678'],
    'missing' => [null, null],
    'too short' => ['123', null],
]);

it('puts the message in the WhatsApp link', function () {
    expect(WhatsApp::chatUrl('01012345678', 'Hi there'))->toBe('https://wa.me/201012345678?text=Hi%20there');
});
