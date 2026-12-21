<?php

use App\Enums\PayrollStatus;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeNotification;
use App\Models\EmployeeRequest;
use App\Models\Incentive;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PayslipItem;
use App\Models\PolicySection;
use App\Models\PublicHoliday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
    seedReferenceData();
    $this->employee = actingAsEmployee();
});

/**
 * A payslip of the given month with one earning and one appealable penalty.
 */
function payslipFor(Employee $employee, int $month, PayrollStatus $status = PayrollStatus::Paid): Payslip
{
    $period = PayrollPeriod::factory()->create(['year' => 2026, 'month' => $month, 'status' => $status]);
    $payslip = Payslip::factory()->for($employee)->create(['payroll_period_id' => $period->id, 'status' => $status]);
    PayslipItem::factory()->for($payslip)->create(['amount' => 12000]);
    PayslipItem::factory()->for($payslip)->create(['kind' => 'deduction', 'category' => 'penalty', 'code' => 'late', 'title_en' => 'Lateness', 'amount' => 60, 'is_appealable' => true]);
    $payslip->recalculate();

    return $payslip;
}

describe('me', function () {
    it('returns the profile', function () {
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $this->employee->id)
            ->assertJsonMissingPath('data.password');
    });

    it('returns the company the employee works at', function () {
        $site = attendanceSite(['name_ar' => 'المقر الرئيسي', 'name_en' => 'Main office']);
        $this->employee->update(['attendance_site_id' => $site->id]);

        $this->getJson('/api/v1/me', ['Accept-Language' => 'ar'])
            ->assertJsonPath('data.company.id', $site->uuid)
            ->assertJsonPath('data.company.name', 'المقر الرئيسي');
    });

    it('falls back to the company name in the settings', function () {
        $this->employee->update(['attendance_site_id' => null]);

        $this->getJson('/api/v1/me', ['Accept-Language' => 'en'])
            ->assertJsonPath('data.company.id', null)
            ->assertJsonPath('data.company.name', 'Whiba');
    });

    it('saves the app settings', function () {
        $this->patchJson('/api/v1/me/settings', ['language' => 'en', 'notifications_enabled' => false, 'fcm_token' => 'abc'])
            ->assertOk();

        expect($this->employee->fresh())
            ->language->toBe('en')
            ->notifications_enabled->toBeFalse()
            ->fcm_token->toBe('abc');
    });

    it('rejects an unsupported language', function () {
        $this->patchJson('/api/v1/me/settings', ['language' => 'fr'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['language'], 'data.errors');
    });
});

describe('home', function () {
    it('returns the greeting, expected pay, leave balance, debt and updates', function () {
        Loan::factory()->for($this->employee)->create(['remaining_amount' => 3500]);
        EmployeeNotification::factory()->for($this->employee)->create();

        $this->getJson('/api/v1/home')
            ->assertOk()
            ->assertJsonPath('data.greeting_name', $this->employee->first_name)
            ->assertJsonPath('data.expected_pay.is_estimate', true)
            ->assertJsonPath('data.leave_balance.available_days', 21)
            ->assertJsonPath('data.debt.remaining_amount', 3500)
            ->assertJsonPath('data.unread_notifications', 1);
    });
});

describe('leaves', function () {
    it('returns every balance and the permissions of the month', function () {
        $this->getJson('/api/v1/leaves/summary')
            ->assertOk()
            ->assertJsonPath('data.annual.available', 21)
            ->assertJsonPath('data.permissions.allowed', 2);
    });

    it('lists leave and permission requests only', function () {
        EmployeeRequest::factory()->for($this->employee)->create(['type' => 'leave', 'payload' => ['from_date' => '2026-12-20', 'to_date' => '2026-12-20', 'days' => 1]]);
        EmployeeRequest::factory()->for($this->employee)->create(['type' => 'complaint']);

        $this->getJson('/api/v1/leaves/requests')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    });

    it('lists upcoming holidays only', function () {
        PublicHoliday::factory()->create(['date' => '2026-12-25']);
        PublicHoliday::factory()->create(['date' => '2026-11-25']);

        $this->getJson('/api/v1/holidays/upcoming')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    });

    it('lists a holiday of several days until its last day, with its end date', function () {
        PublicHoliday::query()->delete();
        PublicHoliday::factory()->create(['date' => '2026-11-30', 'end_date' => '2026-12-03']);

        $this->getJson('/api/v1/holidays/upcoming')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.end_date', '2026-12-03')
            ->assertJsonPath('data.0.days', 4);
    });
});

describe('salary', function () {
    it('lists the payslips of a year without drafts', function () {
        payslipFor($this->employee, 9);
        payslipFor($this->employee, 10);
        payslipFor($this->employee, 11, PayrollStatus::Draft);

        $this->getJson('/api/v1/payslips?year=2026')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.month', 10);
    });

    it('shows one payslip with its items', function () {
        payslipFor($this->employee, 9);

        $this->getJson('/api/v1/payslips/2026/9')
            ->assertOk()
            ->assertJsonPath('data.net', 11940);
    });

    it('returns 404 no_payslip for a month without payslip', function () {
        $this->getJson('/api/v1/payslips/2026/1')
            ->assertNotFound()
            ->assertJsonPath('error_code', 'no_payslip');
    });

    it('does not show another employee\'s payslip', function () {
        payslipFor(Employee::factory()->create(), 9);

        $this->getJson('/api/v1/payslips/2026/9')->assertNotFound();
    });

    it('downloads the payslip as PDF', function () {
        payslipFor($this->employee, 9);

        $response = $this->get('/api/v1/payslips/2026/9/pdf', ['Accept-Language' => 'en'])->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('application/pdf')
            ->and($response->headers->get('Content-Disposition'))->toContain('payslip-2026-09-en.pdf');
    });

    it('returns the benefits of a month with approved incentives', function () {
        payslipFor($this->employee, 9);
        Incentive::factory()->for($this->employee)->create([
            'month' => '2026-09-01', 'amount' => 1500, 'approved_at' => now(), 'approved_by_name' => 'Khaled Samir',
        ]);
        Incentive::factory()->for($this->employee)->create(['month' => '2026-09-01', 'amount' => 999]);

        $this->getJson('/api/v1/benefits?month=2026-09')
            ->assertOk()
            ->assertJsonCount(1, 'data.sections.incentives')
            ->assertJsonPath('data.year_to_date_incentives', 1500);
    });

    it('returns the deductions of a month with the late allowance', function () {
        payslipFor($this->employee, 9);

        $this->getJson('/api/v1/deductions?month=2026-09')
            ->assertOk()
            ->assertJsonPath('data.total', 60)
            ->assertJsonPath('data.legend.penalties', 60)
            ->assertJsonPath('data.late_allowance.total_minutes', 60);
    });
});

describe('loans', function () {
    it('returns the open advance with its schedule', function () {
        $loan = Loan::factory()->for($this->employee)->create();
        LoanInstallment::factory()->for($loan)->count(2)->sequence(['number' => 1], ['number' => 2, 'status' => 'upcoming'])->create();

        $this->getJson('/api/v1/loans/current')
            ->assertOk()
            ->assertJsonPath('data.id', $loan->id)
            ->assertJsonCount(2, 'data.schedule');
    });

    it('returns null when there is no open advance', function () {
        $this->getJson('/api/v1/loans/current')->assertOk()->assertJsonPath('data', null);
    });

    it('lists every advance of the employee only', function () {
        Loan::factory()->for($this->employee)->count(2)->create();
        Loan::factory()->create();

        $this->getJson('/api/v1/loans')->assertOk()->assertJsonCount(2, 'data');
    });
});

describe('documents', function () {
    beforeEach(fn () => Storage::fake('local'));

    it('lists documents with expiry alerts', function () {
        EmployeeDocument::factory()->for($this->employee)->create(['expires_at' => '2026-12-20']);
        EmployeeDocument::factory()->create();

        $this->getJson('/api/v1/documents')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonCount(1, 'data.alerts');
    });

    it('uploads a document', function () {
        $this->post('/api/v1/documents', [
            'title' => 'Passport',
            'file' => UploadedFile::fake()->create('passport.pdf', 200, 'application/pdf'),
            'expires_at' => '2030-01-01',
        ], ['Accept' => 'application/json'])->assertCreated();

        $document = EmployeeDocument::query()->sole();
        expect($document->uploaded_by_type)->toBe(EmployeeDocument::UploadedByEmployee);
        Storage::disk('local')->assertExists($document->file);
    });

    it('rejects an executable upload', function () {
        $this->post('/api/v1/documents', [
            'title' => 'Bad',
            'file' => UploadedFile::fake()->create('bad.exe', 10, 'application/x-msdownload'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file'], 'data.errors');
    });

    it('downloads an own document and refuses another employee\'s', function () {
        Storage::disk('local')->put('documents/a.pdf', '%PDF');
        $own = EmployeeDocument::factory()->for($this->employee)->create(['file' => 'documents/a.pdf']);
        $other = EmployeeDocument::factory()->create(['file' => 'documents/a.pdf']);

        $this->get("/api/v1/documents/{$own->id}/download")->assertOk()->assertDownload();
        $this->getJson("/api/v1/documents/{$other->id}/download")->assertForbidden();
    });
});

describe('policy and notifications', function () {
    it('returns the policy sections in the requested language', function () {
        PolicySection::factory()->create(['title_en' => 'Working hours']);

        $this->getJson('/api/v1/policy', ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.version', '3')
            ->assertJsonFragment(['title' => 'Working hours']);
    });

    it('lists own and broadcast notifications grouped by day', function () {
        EmployeeNotification::factory()->for($this->employee)->create();
        EmployeeNotification::factory()->create(['employee_id' => null]);
        EmployeeNotification::factory()->create();

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.groups.0.key', 'today');
    });

    it('marks one notification as read', function () {
        $notification = EmployeeNotification::factory()->for($this->employee)->create();

        $this->postJson("/api/v1/notifications/{$notification->id}/read")->assertOk();

        expect($notification->fresh()->read_at)->not->toBeNull();
    });

    it('marks broadcast notifications as read for this employee only', function () {
        $broadcast = EmployeeNotification::factory()->create(['employee_id' => null]);
        EmployeeNotification::factory()->for($this->employee)->create();

        $this->postJson('/api/v1/notifications/read-all')->assertOk();

        expect(EmployeeNotification::query()->unreadBy($this->employee)->count())->toBe(0)
            ->and($broadcast->readers()->count())->toBe(1);
    });

    it('returns 403 when marking another employee\'s notification', function () {
        $notification = EmployeeNotification::factory()->create();

        $this->postJson("/api/v1/notifications/{$notification->id}/read")->assertForbidden();
    });
});

it('refuses a dashboard session on the employee API', function () {
    $this->app['auth']->forgetGuards();

    $this->actingAs(User::factory()->create(), 'web')
        ->getJson('/api/v1/me')
        ->assertUnauthorized();
});
