<?php

use App\Enums\PayrollStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Filament\Resources\AttendanceRecordResource\Pages\ManageAttendanceRecords;
use App\Filament\Resources\EmployeeRequestResource\Pages\ListEmployeeRequests;
use App\Filament\Resources\EmployeeRequestResource\Pages\ViewEmployeeRequest;
use App\Filament\Resources\EmployeeResource\Pages\EditEmployee;
use App\Filament\Resources\EmployeeResource\RelationManagers;
use App\Filament\Resources\LoanResource\Pages\ViewLoan;
use App\Filament\Resources\LoanResource\RelationManagers\InstallmentsRelationManager;
use App\Filament\Resources\PayrollPeriodResource\Pages\ViewPayrollPeriod;
use App\Filament\Resources\PayrollPeriodResource\RelationManagers\PayslipsRelationManager;
use App\Filament\Resources\PayslipResource\Pages\ViewPayslip;
use App\Filament\Resources\PayslipResource\RelationManagers\ItemsRelationManager;
use App\Jobs\GeneratePayslipPdf;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use App\Models\EmployeeRequest;
use App\Models\Loan;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\Shift;
use App\Models\User;
use App\Services\Requests\RequestService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
    seedReferenceData();
});

/**
 * A complaint submitted through the service, so it has its approval steps.
 */
function submittedComplaint(?Employee $employee = null): EmployeeRequest
{
    return app(RequestService::class)->submit(
        $employee ?? Employee::factory()->create(),
        RequestType::Complaint,
        ['kind' => 'complaint', 'title' => 'Noise', 'details' => 'Too loud'],
    );
}

describe('requests', function () {
    it('counts a request as read once it is opened', function () {
        $request = submittedComplaint();
        $user = dashboardUser(User::RoleHr);
        $this->actingAs($user);

        expect($request->category->value)->toBe('complaints')->and($request->read_at)->toBeNull();

        Livewire::test(ListEmployeeRequests::class)
            ->assertCanSeeTableRecords([$request]);

        Livewire::test(ViewEmployeeRequest::class, ['record' => $request->getRouteKey()]);

        expect($request->fresh()->read_at)->not->toBeNull()
            ->and($request->fresh()->read_by)->toBe($user->id);

        Livewire::test(ListEmployeeRequests::class)
            ->assertCanNotSeeTableRecords([$request])
            ->set('activeTab', 'complaints')
            ->assertCanSeeTableRecords([$request])
            ->set('activeTab', 'financial')
            ->assertCanNotSeeTableRecords([$request]);
    });

    it('lets HR approve a request and notifies the employee', function () {
        $request = submittedComplaint();
        $this->actingAs(dashboardUser(User::RoleHr));

        Livewire::test(ViewEmployeeRequest::class, ['record' => $request->getRouteKey()])
            ->callAction('approve', ['note' => 'OK'])
            ->assertHasNoActionErrors();

        expect($request->fresh()->status)->toBe(RequestStatus::Approved)
            ->and(EmployeeNotification::query()->where('employee_id', $request->employee_id)->exists())->toBeTrue();
    });

    it('requires a reason to reject', function () {
        $request = submittedComplaint();
        $this->actingAs(dashboardUser(User::RoleHr));

        Livewire::test(ViewEmployeeRequest::class, ['record' => $request->getRouteKey()])
            ->callAction('reject', ['note' => ''])
            ->assertHasActionErrors(['note' => 'required']);

        Livewire::test(ViewEmployeeRequest::class, ['record' => $request->getRouteKey()])
            ->callAction('reject', ['note' => 'Not enough details']);

        expect($request->fresh())
            ->status->toBe(RequestStatus::Rejected)
            ->decision_note->toBe('Not enough details');
    });

    it('hides approval from the finance role at the HR step', function () {
        $request = submittedComplaint();
        $this->actingAs(dashboardUser(User::RoleFinance));

        Livewire::test(ViewEmployeeRequest::class, ['record' => $request->getRouteKey()])
            ->assertActionHidden('approve');
    });

    it('lets a manager decide only the requests of the team', function () {
        $manager = Employee::factory()->create();
        $teamRequest = app(RequestService::class)->submit(
            Employee::factory()->create(['manager_id' => $manager->id]),
            RequestType::Advance,
            ['amount' => 1000, 'installments' => 3, 'reason' => 'x', 'agree' => true],
        );
        $user = dashboardUser(User::RoleManager, ['employee_id' => $manager->id]);

        expect($user->can('approve', $teamRequest))->toBeTrue()
            ->and($user->can('approve', submittedComplaint()))->toBeFalse();
    });
});

describe('attendance', function () {
    it('records a manual punch with its note', function () {
        $employee = Employee::factory()->create(['shift_id' => Shift::factory()->create()->id]);
        $this->actingAs(dashboardUser(User::RoleHr));

        Livewire::test(ManageAttendanceRecords::class)
            ->callAction('manual_punch', [
                'employee_id' => $employee->id,
                'date' => '2026-12-01',
                'check_in' => '09:30',
                'check_out' => '17:00',
                'note' => 'Phone was broken',
            ])
            ->assertHasNoActionErrors();

        expect(AttendanceRecord::query()->sole())
            ->late_minutes->toBe(30)
            ->notes->toContain('Phone was broken');
    });

    it('requires a note for a manual punch', function () {
        $this->actingAs(dashboardUser(User::RoleHr));

        Livewire::test(ManageAttendanceRecords::class)
            ->callAction('manual_punch', ['employee_id' => Employee::factory()->create()->id, 'date' => '2026-12-01', 'check_in' => '09:00'])
            ->assertHasActionErrors(['note' => 'required']);
    });
});

describe('payroll', function () {
    it('generates, approves and pays a period', function () {
        Queue::fake();
        Employee::factory()->count(2)->create(['basic_salary' => 10000]);
        $period = PayrollPeriod::factory()->create(['year' => 2026, 'month' => 11]);
        $this->actingAs(dashboardUser(User::RoleFinance));

        $page = Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()]);

        $page->callAction('generate');
        expect($period->fresh()->status)->toBe(PayrollStatus::InPreparation)
            ->and($period->payslips()->count())->toBe(2);

        $page->callAction('approve');
        expect($period->fresh()->status)->toBe(PayrollStatus::Approved);
        Queue::assertPushed(GeneratePayslipPdf::class, 2);

        $page->callAction('mark_paid');
        expect($period->fresh()->status)->toBe(PayrollStatus::Paid);

        Livewire::test(ViewPayrollPeriod::class, ['record' => $period->getRouteKey()])
            ->assertActionHidden('generate');
    });

    it('does not let HR approve payroll', function () {
        $period = PayrollPeriod::factory()->create(['status' => PayrollStatus::InPreparation]);
        $this->actingAs(dashboardUser(User::RoleHr));

        $this->get("/admin/payroll-periods/{$period->id}")->assertForbidden();
    });
});

it('renders every relation manager of an employee', function (string $manager) {
    $employee = Employee::factory()->create();
    $this->actingAs(dashboardUser());

    Livewire::test($manager, ['ownerRecord' => $employee, 'pageClass' => EditEmployee::class])
        ->assertSuccessful();
})->with([
    RelationManagers\LeaveBalancesRelationManager::class,
    RelationManagers\DocumentsRelationManager::class,
    RelationManagers\LoansRelationManager::class,
    RelationManagers\AttendanceRecordsRelationManager::class,
    RelationManagers\RequestsRelationManager::class,
]);

it('renders the payslips, payslip items and installments relation managers', function () {
    $this->actingAs(dashboardUser());
    $this->seed(DemoDataSeeder::class);

    $payslip = Payslip::query()->has('items')->firstOrFail();
    $loan = Loan::query()->has('installments')->firstOrFail();

    Livewire::test(PayslipsRelationManager::class, ['ownerRecord' => $payslip->period, 'pageClass' => ViewPayrollPeriod::class])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$payslip]);
    Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $payslip, 'pageClass' => ViewPayslip::class])
        ->assertSuccessful();
    Livewire::test(InstallmentsRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewLoan::class])
        ->assertSuccessful()
        ->assertCountTableRecords($loan->installments()->count());
});
