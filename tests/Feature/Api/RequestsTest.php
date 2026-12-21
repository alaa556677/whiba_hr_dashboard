<?php

use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\Payslip;
use App\Models\PayslipItem;
use App\Models\Shift;
use App\Services\Leaves\LeaveService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
    seedReferenceData();
    Storage::fake('local');

    $this->manager = Employee::factory()->create(['first_name' => 'Khaled', 'last_name' => 'Samir']);
    $this->employee = actingAsEmployee(Employee::factory()->create([
        'manager_id' => $this->manager->id,
        'shift_id' => Shift::factory()->create()->id,
    ]));
});

function leaveBody(array $overrides = []): array
{
    return ['type' => 'leave', 'leave_type' => 'annual', 'from_date' => '2026-12-13', 'to_date' => '2026-12-15', ...$overrides];
}

describe('categories', function () {
    it('stores the category of a request and filters the list by it', function () {
        $this->postJson('/api/v1/requests', leaveBody())
            ->assertCreated()
            ->assertJsonPath('data.category', 'attendance_leaves')
            ->assertJsonPath('data.is_seen', false);

        expect(EmployeeRequest::query()->sole()->category->value)->toBe('attendance_leaves');

        $this->getJson('/api/v1/requests?category=attendance_leaves')->assertOk()->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/requests?category=financial')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/requests?category=unknown')->assertUnprocessable();
    });

    it('lists the four categories with their types in form-data', function () {
        $this->getJson('/api/v1/requests/form-data')
            ->assertOk()
            ->assertJsonCount(4, 'data.categories')
            ->assertJsonPath('data.categories.0.code', 'attendance_leaves')
            ->assertJsonPath('data.categories.3.types.0.code', 'certificate');
    });
});

describe('store', function () {
    it('creates a leave request that waits for the direct manager', function () {
        $this->postJson('/api/v1/requests', leaveBody())
            ->assertCreated()
            ->assertJsonPath('data.type', 'leave')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.current_step', 'manager')
            ->assertJsonPath('message', __('api.messages.request_sent_to_manager', ['name' => 'Khaled Samir']));

        expect(EmployeeRequest::query()->sole()->payloadValue('days'))->toEqual(3);
    });

    it('skips the manager step when the employee has no manager', function () {
        $this->employee->update(['manager_id' => null]);

        $this->postJson('/api/v1/requests', leaveBody())
            ->assertCreated()
            ->assertJsonPath('data.current_step', 'hr');
    });

    it('rejects an annual leave starting too soon with notice_too_short', function () {
        $this->postJson('/api/v1/requests', leaveBody(['from_date' => '2026-12-03', 'to_date' => '2026-12-03']))
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'notice_too_short');
    });

    it('rejects a leave longer than the balance with insufficient_balance', function () {
        $annual = LeaveType::query()->where('code', 'annual')->first();
        app(LeaveService::class)->balance($this->employee, $annual, 2026)->update(['used_days' => 20]);

        $this->postJson('/api/v1/requests', leaveBody())
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'insufficient_balance')
            ->assertJsonPath('data.available_days', 1);
    });

    it('rejects a leave over the weekend only with no_working_days', function () {
        $this->postJson('/api/v1/requests', leaveBody(['from_date' => '2026-12-11', 'to_date' => '2026-12-12']))
            ->assertJsonPath('error_code', 'no_working_days');
    });

    it('rejects an overlapping leave with overlapping_request', function () {
        $this->postJson('/api/v1/requests', leaveBody())->assertCreated();

        $this->postJson('/api/v1/requests', leaveBody(['from_date' => '2026-12-14', 'to_date' => '2026-12-16']))
            ->assertJsonPath('error_code', 'overlapping_request');
    });

    it('requires an attachment for sick leave', function () {
        $this->postJson('/api/v1/requests', leaveBody(['leave_type' => 'sick', 'from_date' => '2026-12-02', 'to_date' => '2026-12-02']))
            ->assertJsonPath('error_code', 'attachment_required');
    });

    it('stores the attachment of a sick leave', function () {
        $this->post('/api/v1/requests', leaveBody([
            'leave_type' => 'sick', 'from_date' => '2026-12-02', 'to_date' => '2026-12-02',
            'attachment' => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf'),
        ]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonCount(1, 'data.files');

        $request = EmployeeRequest::query()->sole();
        Storage::disk('local')->assertExists($request->attachments[0]['path']);

        $this->get("/api/v1/requests/{$request->id}/files/0")->assertOk()->assertDownload('report.pdf');
    });

    it('limits permissions per month with permission_limit_reached', function () {
        $body = ['type' => 'permission', 'permission_type' => 'during_shift', 'date' => '2026-12-03', 'from_time' => '11:00', 'to_time' => '12:00', 'reason' => 'Bank'];

        $this->postJson('/api/v1/requests', $body)->assertCreated();
        $this->postJson('/api/v1/requests', $body)->assertCreated();
        $this->postJson('/api/v1/requests', $body)->assertJsonPath('error_code', 'permission_limit_reached');
    });

    it('rejects a permission longer than allowed with permission_too_long', function () {
        $this->postJson('/api/v1/requests', ['type' => 'permission', 'permission_type' => 'during_shift', 'date' => '2026-12-03', 'from_time' => '09:00', 'to_time' => '12:00', 'reason' => 'x'])
            ->assertJsonPath('error_code', 'permission_too_long');
    });

    it('rejects a punch correction for a closed month with deadline_passed', function () {
        $this->postJson('/api/v1/requests', ['type' => 'correction', 'date' => '2026-10-15', 'missing_punch' => 'check_in', 'actual_time' => '09:00', 'reason' => 'forgot'])
            ->assertJsonPath('error_code', 'deadline_passed');
    });

    it('routes an advance to the manager then finance', function () {
        $this->postJson('/api/v1/requests', ['type' => 'advance', 'amount' => 3000, 'installments' => 6, 'reason' => 'medical', 'agree' => true])
            ->assertCreated()
            ->assertJsonPath('data.steps.0.step', 'manager')
            ->assertJsonPath('data.steps.1.step', 'finance');
    });

    it('rejects an advance above the maximum', function () {
        $this->postJson('/api/v1/requests', ['type' => 'advance', 'amount' => 20000, 'installments' => 6, 'reason' => 'medical', 'agree' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount'], 'data.errors');
    });

    it('returns 404 loan_not_found for an early payment without an open advance', function () {
        $this->postJson('/api/v1/requests', ['type' => 'early_payment', 'loan_id' => 999, 'mode' => 'full', 'method' => 'cash'])
            ->assertNotFound()
            ->assertJsonPath('error_code', 'loan_not_found');
    });

    it('rejects an early payment above the remaining amount', function () {
        $loan = Loan::factory()->for($this->employee)->create(['remaining_amount' => 1000]);

        $this->postJson('/api/v1/requests', ['type' => 'early_payment', 'loan_id' => $loan->id, 'mode' => 'partial', 'amount' => 1500, 'method' => 'cash'])
            ->assertJsonPath('error_code', 'amount_exceeds_remaining');
    });

    it('sends a confidential complaint straight to HR', function () {
        $this->postJson('/api/v1/requests', ['type' => 'complaint', 'kind' => 'complaint', 'title' => 'Issue', 'details' => 'Details', 'is_confidential' => true])
            ->assertCreated()
            ->assertJsonPath('data.current_step', 'hr');

        expect(EmployeeRequest::query()->sole()->is_confidential)->toBeTrue();
    });

    it('rejects a second appeal of the same deduction with duplicate_appeal', function () {
        $item = PayslipItem::factory()->create([
            'payslip_id' => Payslip::factory()->for($this->employee)->create()->id,
            'kind' => 'deduction', 'category' => 'penalty', 'code' => 'late', 'amount' => 60, 'is_appealable' => true,
        ]);
        $body = ['type' => 'deduction_appeal', 'payslip_item_id' => $item->id, 'reason' => 'qr_problem', 'details' => 'The code did not work'];

        $this->postJson('/api/v1/requests', $body)->assertCreated();
        $this->postJson('/api/v1/requests', $body)->assertJsonPath('error_code', 'duplicate_appeal');
    });

    it('rejects an unknown type', function () {
        $this->postJson('/api/v1/requests', ['type' => 'holiday'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type'], 'data.errors');
    });
});

describe('read and cancel', function () {
    it('lists only the employee\'s requests, filtered by status', function () {
        EmployeeRequest::factory()->for($this->employee)->create();
        EmployeeRequest::factory()->for($this->employee)->create(['status' => RequestStatus::Rejected]);
        EmployeeRequest::factory()->create();

        $this->getJson('/api/v1/requests?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.meta.total', 1);
    });

    it('shows a request with its steps', function () {
        $request = EmployeeRequest::factory()->for($this->employee)->create();

        $this->getJson("/api/v1/requests/{$request->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $request->id);
    });

    it('returns 403 for another employee\'s request', function () {
        $request = EmployeeRequest::factory()->create();

        $this->getJson("/api/v1/requests/{$request->id}")->assertForbidden();
        $this->postJson("/api/v1/requests/{$request->id}/cancel")->assertForbidden();
    });

    it('cancels a pending request', function () {
        $request = EmployeeRequest::factory()->for($this->employee)->create();

        $this->postJson("/api/v1/requests/{$request->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    });

    it('refuses to cancel a decided request', function () {
        $request = EmployeeRequest::factory()->for($this->employee)->create(['status' => RequestStatus::Approved, 'current_step' => null]);

        $this->postJson("/api/v1/requests/{$request->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'request_not_pending');
    });

    it('returns the form data for every type', function () {
        $this->getJson('/api/v1/requests/form-data')
            ->assertOk()
            ->assertJsonPath('data.direct_manager.name', 'Khaled Samir')
            ->assertJsonPath('data.permissions.allowed', 2)
            ->assertJsonPath('data.advance.installment_choices', [3, 6, 10, 12])
            ->assertJsonStructure(['data' => ['advance' => ['net_salary']]])
            ->assertJsonStructure(['data' => ['leave_types', 'colleagues', 'correction_deadline', 'appealable_deductions']]);
    });

    it('downloads the issued certificate', function () {
        Storage::disk('local')->put('certificates/1.pdf', '%PDF-1.4');
        $request = EmployeeRequest::factory()->for($this->employee)->create(['status' => RequestStatus::Completed, 'result_file' => 'certificates/1.pdf']);

        $this->get("/api/v1/requests/{$request->id}/result")->assertOk()->assertDownload();
    });

    it('returns 404 when the request has no issued file', function () {
        $request = EmployeeRequest::factory()->for($this->employee)->create();

        $this->getJson("/api/v1/requests/{$request->id}/result")->assertNotFound()->assertJsonPath('error_code', 'not_found');
    });
});
