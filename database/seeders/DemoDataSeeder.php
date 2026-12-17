<?php

namespace Database\Seeders;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\CustodyCategory;
use App\Enums\CustodyCondition;
use App\Enums\DocumentCategory;
use App\Enums\IncentiveType;
use App\Enums\ItemStatus;
use App\Enums\NotificationCategory;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Enums\PayslipItemCategory;
use App\Enums\QrMode;
use App\Enums\RequestStatus;
use App\Enums\RequestStepName;
use App\Enums\RequestType;
use App\Enums\ShiftPeriod;
use App\Enums\StepStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSite;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeNotification;
use App\Models\EmployeeRequest;
use App\Models\Incentive;
use App\Models\JobTitle;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PublicHoliday;
use App\Models\Shift;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Leaves\LeaveService;
use App\Services\Payroll\LoanService;
use App\Services\Requests\RequestPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Demo data from the spec (section 8): Ahmed Mahmoud, Senior Accountant in Finance,
 * managed by Khaled Samir, shift 9–17 at the "Main office"; September 2026 payslip
 * with a net of 14,350 EGP; an advance of 5,000 EGP over 10 installments; requests
 * in every status.
 */
class DemoDataSeeder extends Seeder
{
    /** Password of every demo employee (they log in with phone or email). */
    public const EmployeePassword = 'Whiba@2026';

    /** @var array<string, User> */
    private array $users = [];

    public function run(): void
    {
        $this->users();

        $finance = Department::query()->create(['name_ar' => 'الإدارة المالية', 'name_en' => 'Finance Dept']);
        $hrDepartment = Department::query()->create(['name_ar' => 'الموارد البشرية', 'name_en' => 'Human Resources']);
        $sales = Department::query()->create(['name_ar' => 'المبيعات', 'name_en' => 'Sales']);

        $titles = [
            'senior_accountant' => JobTitle::query()->create(['name_ar' => 'محاسب أول', 'name_en' => 'Senior Accountant', 'department_id' => $finance->id]),
            'finance_manager' => JobTitle::query()->create(['name_ar' => 'مدير مالي', 'name_en' => 'Finance Manager', 'department_id' => $finance->id]),
            'accountant' => JobTitle::query()->create(['name_ar' => 'محاسب', 'name_en' => 'Accountant', 'department_id' => $finance->id]),
            'hr_specialist' => JobTitle::query()->create(['name_ar' => 'أخصائي موارد بشرية', 'name_en' => 'HR Specialist', 'department_id' => $hrDepartment->id]),
            'sales_rep' => JobTitle::query()->create(['name_ar' => 'مندوب مبيعات', 'name_en' => 'Sales Representative', 'department_id' => $sales->id]),
        ];

        $shift = Shift::query()->create([
            'name' => 'دوام صباحي 9–17',
            'period' => ShiftPeriod::Morning,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'work_days' => [0, 1, 2, 3, 4],
            'grace_minutes' => 0,
        ]);

        $site = AttendanceSite::query()->create([
            'name_ar' => 'المقر الرئيسي',
            'name_en' => 'Main office',
            'latitude' => 30.0444196,
            'longitude' => 31.2357116,
            'radius_meters' => 15,
            'timezone' => 'Africa/Cairo',
            'is_active' => true,
            'qr_mode' => QrMode::Rotating,
            'qr_rotation_seconds' => 30,
        ]);

        $khaled = $this->employee('EMP-1001', 'Khaled', 'Samir', '+201000000002', 'khaled.samir@whiba.test', $finance, $titles['finance_manager'], $shift, null, 22000, 6000, '2019-03-01');
        $ahmed = $this->employee('EMP-1024', 'Ahmed', 'Mahmoud', '+201000000001', 'ahmed.mahmoud@whiba.test', $finance, $titles['senior_accountant'], $shift, $khaled, 12000, 4000, '2022-02-01', [
            ['code' => 'transport', 'name_ar' => 'بدل انتقال', 'name_en' => 'Transport allowance', 'amount' => 1000],
            ['code' => 'meal', 'name_ar' => 'بدل وجبة', 'name_en' => 'Meal allowance', 'amount' => 600],
        ]);
        $finance->update(['head_employee_id' => $khaled->id]);

        $others = [
            $this->employee('EMP-1031', 'Mona', 'Adel', '+201000000003', 'mona.adel@whiba.test', $finance, $titles['accountant'], $shift, $khaled, 9000, 4000, '2023-06-15'),
            $this->employee('EMP-1042', 'Omar', 'Hassan', '+201000000004', 'omar.hassan@whiba.test', $finance, $titles['accountant'], $shift, $khaled, 8500, 4000, '2024-01-10'),
            $this->employee('EMP-1050', 'Sara', 'Ibrahim', '+201000000005', 'sara.ibrahim@whiba.test', $hrDepartment, $titles['hr_specialist'], $shift, null, 11000, 4000, '2021-09-01'),
            $this->employee('EMP-1063', 'Youssef', 'Nabil', '+201000000006', 'youssef.nabil@whiba.test', $sales, $titles['sales_rep'], $shift, null, 7000, 3500, '2025-04-01'),
        ];
        $hrDepartment->update(['head_employee_id' => $others[2]->id]);

        $this->users[User::RoleManager]->update(['employee_id' => $khaled->id]);

        $everyone = collect([$khaled, $ahmed, ...$others]);
        Employee::query()->whereKey($everyone->pluck('id'))->update(['attendance_site_id' => $site->id]);

        $this->leaveBalances($everyone);
        $this->attendance($everyone, $ahmed);

        $loan = $this->advance($ahmed);
        $this->septemberPayslip($ahmed, $loan);
        $this->requests($ahmed, $others[0], $loan);
        $this->documents($ahmed);
        $this->custody($ahmed);
        $this->notifications($ahmed);
    }

    /**
     * The custody items shown in the app's sample: a laptop and an access card.
     */
    private function custody(Employee $ahmed): void
    {
        $ahmed->custodyItems()->create([
            'name_ar' => 'لابتوب Dell Latitude 5420', 'name_en' => 'Dell Latitude 5420 laptop',
            'category' => CustodyCategory::Laptop, 'serial_number' => 'DL-5420-88731',
            'received_at' => '2022-02-01', 'condition' => CustodyCondition::Good,
            'handed_by' => $this->users[User::RoleHr]->id,
        ]);

        $ahmed->custodyItems()->create([
            'name_ar' => 'كارت دخول المبنى', 'name_en' => 'Building access card',
            'category' => CustodyCategory::AccessCard, 'serial_number' => null,
            'received_at' => '2022-02-01', 'condition' => CustodyCondition::NeedsMaintenance,
            'handed_by' => $this->users[User::RoleHr]->id,
        ]);
    }

    private function users(): void
    {
        $password = 'password';

        foreach ([
            User::RoleSuperAdmin => ['Super Admin', 'admin@whiba.test'],
            User::RoleHr => ['HR Officer', 'hr@whiba.test'],
            User::RoleFinance => ['Finance Officer', 'finance@whiba.test'],
            User::RoleManager => ['Khaled Samir (manager)', 'manager@whiba.test'],
        ] as $role => [$name, $email]) {
            $user = User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => $password,
                'is_active' => true,
                'locale' => 'ar',
            ]);
            $user->syncRoles([$role]);
            $this->users[$role] = $user;
        }

        $this->command?->newLine();
        $this->command?->info('Dashboard (/admin) logins — change these passwords after the first login:');
        $this->command?->table(['Role', 'Email', 'Password'], collect($this->users)->map(fn (User $user, string $role): array => [$role, $user->email, $password])->values()->all());
        $this->command?->info('Demo employees (mobile app) log in with their username, phone or email and the password '.self::EmployeePassword.' (e.g. ahmed.mahmoud or +201000000001).');
    }

    /**
     * @param  list<array{code: string, name_ar: string, name_en: string, amount: float|int}>  $allowances
     */
    private function employee(string $code, string $first, string $last, string $phone, string $email, Department $department, JobTitle $title, Shift $shift, ?Employee $manager, float $salary, float $insured, string $hired, array $allowances = []): Employee
    {
        return Employee::query()->create([
            'employee_code' => $code,
            'username' => mb_strtolower("{$first}.{$last}"),
            'first_name' => $first,
            'last_name' => $last,
            'phone' => $phone,
            'email' => $email,
            'password' => self::EmployeePassword,
            'must_change_password' => false,
            'department_id' => $department->id,
            'job_title_id' => $title->id,
            'shift_id' => $shift->id,
            'manager_id' => $manager?->id,
            'hire_date' => $hired,
            'basic_salary' => $salary,
            'insured_wage' => $insured,
            'allowances' => $allowances,
            'payment_method' => PaymentMethod::BankTransfer,
            'bank_name' => 'CIB',
            'bank_account_last4' => substr(preg_replace('/\D/', '', $phone), -4),
            'national_id' => '2900101'.substr(preg_replace('/\D/', '', $phone), -7),
            'national_id_expires_at' => '2029-01-01',
            'language' => 'ar',
        ]);
    }

    /**
     * @param  Collection<int, Employee>  $employees
     */
    private function leaveBalances($employees): void
    {
        $leaves = app(LeaveService::class);
        $annual = LeaveType::query()->where('code', LeaveType::Annual)->firstOrFail();
        $casual = LeaveType::query()->where('code', LeaveType::Casual)->firstOrFail();
        $sick = LeaveType::query()->where('code', LeaveType::Sick)->firstOrFail();

        foreach ($employees as $index => $employee) {
            $leaves->balance($employee, $annual, 2026)->update(['used_days' => 6 + $index, 'carried_over_days' => 2]);
            $leaves->balance($employee, $casual, 2026)->update(['used_days' => min(7, $index + 1)]);
            $leaves->balance($employee, $sick, 2026)->update(['used_days' => $index % 3]);
        }
    }

    /**
     * Working days of November and December 2026 up to yesterday, with a few late arrivals and one absence.
     *
     * @param  Collection<int, Employee>  $employees
     */
    private function attendance($employees, Employee $ahmed): void
    {
        $calculator = app(AttendanceCalculator::class);
        $site = AttendanceSite::query()->firstOrFail();
        $yesterday = CarbonImmutable::now('Africa/Cairo')->subDay()->startOfDay();
        $day = CarbonImmutable::create(2026, 11, 1, 0, 0, 0, 'Africa/Cairo');
        mt_srand(2026);

        while ($day->lessThanOrEqualTo($yesterday)) {
            if (! in_array($day->dayOfWeek, [0, 1, 2, 3, 4], true) || PublicHoliday::isHoliday($day->toDateString())) {
                $day = $day->addDay();

                continue;
            }

            foreach ($employees as $index => $employee) {
                $isAbsent = $employee->isNot($ahmed) && $index === 4 && $day->day === 18;
                $record = new AttendanceRecord([
                    'employee_id' => $employee->id,
                    'date' => $day->toDateString(),
                    'shift_id' => $employee->shift_id,
                ]);

                if ($isAbsent) {
                    $record->status = AttendanceStatus::Absent;
                    $record->closed_at = $day->endOfDay()->utc();
                    $record->save();

                    continue;
                }

                $lateMinutes = mt_rand(1, 10) > 8 ? mt_rand(5, 25) : 0;
                $checkIn = $day->setTime(8, 45)->addMinutes(mt_rand(0, 14) + ($lateMinutes ? 15 + $lateMinutes : 0));
                $checkOut = $day->setTime(17, 0)->addMinutes(mt_rand(0, 45));

                $record->fill([
                    'check_in_at' => $checkIn->utc(),
                    'check_out_at' => $checkOut->utc(),
                    'check_in_site_id' => $site->id,
                    'check_out_site_id' => $site->id,
                    'check_in_method' => AttendanceMethod::Barcode,
                    'check_out_method' => AttendanceMethod::Barcode,
                    'check_in_lat' => $site->latitude,
                    'check_in_lng' => $site->longitude,
                    'check_in_accuracy' => 8,
                    'closed_at' => $day->endOfDay()->utc(),
                ]);

                $calculator->recompute($record);
            }

            $day = $day->addDay();
        }
    }

    /**
     * 5,000 EGP over 10 installments from September 2026; September to November are paid.
     */
    private function advance(Employee $ahmed): Loan
    {
        $loans = app(LoanService::class);
        $request = $this->makeRequest($ahmed, RequestType::Advance, RequestStatus::Approved, [
            'amount' => 5000,
            'installments' => 10,
            'reason' => 'family',
            'notes' => 'ظروف عائلية',
            'agree' => true,
        ], CarbonImmutable::parse('2026-08-20 10:00'));

        $loan = $loans->create($ahmed, 5000, 10, CarbonImmutable::parse('2026-09-01'), 'family', $request);

        $loan->installments()->orderBy('number')->take(3)->get()
            ->each(fn (LoanInstallment $installment) => $loans->markInstallmentPaid($installment->fresh('loan')));

        return $loan->fresh();
    }

    /**
     * September 2026: 15,550 earnings − 1,200 deductions = 14,350 EGP net, paid on 1 October.
     */
    private function septemberPayslip(Employee $ahmed, Loan $loan): void
    {
        $finance = $this->users[User::RoleFinance];

        $period = PayrollPeriod::query()->create([
            'year' => 2026,
            'month' => 9,
            'pay_date' => '2026-10-01',
            'status' => PayrollStatus::Paid,
            'generated_by' => $finance->id,
            'generated_at' => '2026-09-28 12:00:00',
            'approved_by' => $finance->id,
            'approved_at' => '2026-09-29 12:00:00',
            'paid_at' => '2026-10-01 09:00:00',
        ]);

        $incentive = Incentive::query()->create([
            'employee_id' => $ahmed->id,
            'type' => IncentiveType::Incentive,
            'title_ar' => 'حافز أداء',
            'title_en' => 'Performance incentive',
            'amount' => 1500,
            'month' => '2026-09-01',
            'created_by' => $finance->id,
            'approved_by' => $finance->id,
            'approved_by_name' => 'Khaled Samir',
            'approved_at' => '2026-09-25 12:00:00',
        ]);

        $payslip = Payslip::query()->create([
            'payroll_period_id' => $period->id,
            'employee_id' => $ahmed->id,
            'payment_method' => PaymentMethod::BankTransfer,
            'bank_account_last4' => $ahmed->bank_account_last4,
            'status' => PayrollStatus::Paid,
        ]);

        $installment = $loan->installments()->orderBy('number')->first();

        $items = [
            [PayslipItemCategory::Salary, 'basic_salary', 'الراتب الأساسي', 'Basic salary', 12000, null, null, null],
            [PayslipItemCategory::Allowance, 'transport', 'بدل انتقال', 'Transport allowance', 1000, null, null, null],
            [PayslipItemCategory::Allowance, 'meal', 'بدل وجبة', 'Meal allowance', 600, null, null, null],
            [PayslipItemCategory::Incentive, 'incentive', 'حافز أداء', 'Performance incentive', 1500, 'اعتمده خالد سمير', 'Approved by Khaled Samir', $incentive],
            [PayslipItemCategory::Overtime, 'overtime', 'ساعات إضافية', 'Overtime', 450, '6 ساعات × 75', '6 hours × 75', null],
            [PayslipItemCategory::Legal, 'social_insurance', 'التأمينات الاجتماعية', 'Social insurance', 440, '11% من 4,000', '11% of 4,000', null],
            [PayslipItemCategory::Legal, 'income_tax', 'ضريبة كسب العمل', 'Income tax', 200, null, null, null],
            [PayslipItemCategory::Installment, 'loan_installment', 'قسط سلفة (1 من 10)', 'Advance installment (1 of 10)', 500, null, null, $installment],
            [PayslipItemCategory::Penalty, 'late', 'تأخير', 'Lateness', 60, '14 سبتمبر · ربع يوم', '14 September · quarter day', null],
        ];

        foreach ($items as [$category, $code, $titleAr, $titleEn, $amount, $descriptionAr, $descriptionEn, $source]) {
            $item = $payslip->items()->create([
                'kind' => $category->kind(),
                'category' => $category,
                'code' => $code,
                'title_ar' => $titleAr,
                'title_en' => $titleEn,
                'description_ar' => $descriptionAr,
                'description_en' => $descriptionEn,
                'amount' => $amount,
                'quantity' => $code === 'overtime' ? 6 : null,
                'rate' => $code === 'overtime' ? 75 : null,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'approved_by' => $source instanceof Incentive ? $finance->id : null,
                'is_appealable' => $category === PayslipItemCategory::Penalty,
                'status' => ItemStatus::Active,
            ]);

            if ($source instanceof LoanInstallment) {
                $source->update(['payslip_item_id' => $item->id]);
            }
        }

        $payslip->recalculate();
    }

    private function requests(Employee $ahmed, Employee $mona, Loan $loan): void
    {
        $annual = LeaveType::query()->where('code', LeaveType::Annual)->firstOrFail();
        $casual = LeaveType::query()->where('code', LeaveType::Casual)->firstOrFail();

        $this->makeRequest($ahmed, RequestType::Leave, RequestStatus::Pending, [
            'leave_type' => $annual->code, 'leave_type_name_ar' => $annual->name_ar, 'leave_type_name_en' => $annual->name_en,
            'from_date' => '2026-12-20', 'to_date' => '2026-12-24', 'days' => 5, 'half_day' => false, 'notes' => 'إجازة عائلية',
        ], CarbonImmutable::parse('2026-12-03 09:30'));

        $this->makeRequest($ahmed, RequestType::Leave, RequestStatus::Approved, [
            'leave_type' => $casual->code, 'leave_type_name_ar' => $casual->name_ar, 'leave_type_name_en' => $casual->name_en,
            'from_date' => '2026-10-12', 'to_date' => '2026-10-12', 'days' => 1, 'half_day' => false,
        ], CarbonImmutable::parse('2026-10-11 08:00'));

        $this->makeRequest($ahmed, RequestType::Permission, RequestStatus::Approved, [
            'permission_type' => 'late_morning', 'date' => '2026-11-10', 'from_time' => '09:00', 'to_time' => '10:30', 'reason' => 'موعد طبي',
        ], CarbonImmutable::parse('2026-11-09 15:00'));

        $this->makeRequest($ahmed, RequestType::Mission, RequestStatus::Rejected, [
            'mission_type' => 'external', 'date' => '2026-11-16', 'end_date' => '2026-11-16', 'client' => 'Nile Trading', 'transport' => 'company_car', 'purpose' => 'مراجعة حسابات العميل',
        ], CarbonImmutable::parse('2026-11-12 11:00'), 'تم تأجيل الزيارة');

        $this->makeRequest($ahmed, RequestType::Certificate, RequestStatus::Completed, [
            'addressed_to' => 'bank', 'entity_name' => 'CIB', 'language' => 'ar', 'copies' => 1, 'period' => 'current_month', 'show_details' => true, 'delivery' => 'stamped',
        ], CarbonImmutable::parse('2026-11-02 10:00'));

        $this->makeRequest($ahmed, RequestType::Correction, RequestStatus::Pending, [
            'date' => '2026-12-02', 'missing_punch' => 'check_out', 'actual_time' => '17:10', 'reason' => 'forgot', 'notes' => 'نسيت تسجيل الانصراف',
        ], CarbonImmutable::parse('2026-12-03 08:10'), null, RequestStepName::Hr);

        $this->makeRequest($ahmed, RequestType::EarlyPayment, RequestStatus::Cancelled, [
            'loan_id' => $loan->id, 'mode' => 'partial', 'amount' => 1000, 'method' => 'cash',
        ], CarbonImmutable::parse('2026-11-20 13:00'));

        $penalty = Payslip::query()->where('employee_id', $ahmed->id)->firstOrFail()->items()->where('code', 'late')->firstOrFail();
        $this->makeRequest($ahmed, RequestType::DeductionAppeal, RequestStatus::Pending, [
            'payslip_item_id' => $penalty->id, 'reason' => 'qr_problem', 'details' => 'رمز QR لم يعمل صباح 14 سبتمبر',
            'item_title_ar' => $penalty->title_ar, 'item_title_en' => $penalty->title_en, 'item_amount' => (float) $penalty->amount,
        ], CarbonImmutable::parse('2026-10-03 09:00'));

        $this->makeRequest($mona, RequestType::Complaint, RequestStatus::Pending, [
            'kind' => 'complaint', 'subject' => null, 'title' => 'التكييف في قسم الحسابات', 'details' => 'التكييف لا يعمل منذ أسبوع.', 'is_confidential' => false,
        ], CarbonImmutable::parse('2026-12-01 12:00'));

        $this->makeRequest($mona, RequestType::Complaint, RequestStatus::Pending, [
            'kind' => 'grievance', 'subject' => 'performance', 'title' => 'تظلم من تقييم الأداء', 'details' => 'أرجو مراجعة تقييم الربع الثالث.', 'is_confidential' => true,
        ], CarbonImmutable::parse('2026-12-02 12:00'));
    }

    /**
     * A request with its approval steps already decided according to its status.
     *
     * @param  array<string, mixed>  $payload
     */
    private function makeRequest(Employee $employee, RequestType $type, RequestStatus $status, array $payload, CarbonImmutable $at, ?string $note = null, ?RequestStepName $pendingAt = null): EmployeeRequest
    {
        $isConfidential = (bool) ($payload['is_confidential'] ?? false);
        $request = new EmployeeRequest([
            'employee_id' => $employee->id,
            'type' => $type,
            'status' => $status,
            'payload' => $payload,
            'is_confidential' => $isConfidential,
        ]);
        $request->setRelation('employee', $employee);
        $presenter = app(RequestPresenter::class);
        $request->title = $presenter->title($request, 'ar');
        $request->summary = $presenter->summary($request, 'ar');

        $steps = $type->steps($isConfidential);
        $decider = fn (RequestStepName $step): User => match ($step) {
            RequestStepName::Manager => $this->users[User::RoleManager],
            RequestStepName::Hr => $this->users[User::RoleHr],
            RequestStepName::Finance => $this->users[User::RoleFinance],
        };

        if (in_array($status, [RequestStatus::Approved, RequestStatus::Rejected, RequestStatus::Completed], true)) {
            $request->decided_by = $decider(end($steps))->id;
            $request->decided_at = $at->addHours(5);
            $request->decision_note = $note;
        }

        $request->created_at = $at;
        $request->updated_at = $at;
        $request->save();

        $reachedPending = false;

        foreach ($steps as $sort => $step) {
            $stepStatus = match ($status) {
                RequestStatus::Approved, RequestStatus::Completed => StepStatus::Approved,
                RequestStatus::Rejected => $sort === count($steps) - 1 ? StepStatus::Rejected : StepStatus::Approved,
                RequestStatus::Cancelled => StepStatus::Skipped,
                RequestStatus::Pending => ($pendingAt !== null && ! $reachedPending && $step !== $pendingAt) ? StepStatus::Approved : StepStatus::Pending,
            };

            if ($status === RequestStatus::Pending && $stepStatus === StepStatus::Pending && ! $reachedPending) {
                $reachedPending = true;
                $request->current_step = $step;
            }

            $isDecided = in_array($stepStatus, [StepStatus::Approved, StepStatus::Rejected], true);

            $request->steps()->create([
                'step' => $step,
                'sort' => $sort,
                'status' => $stepStatus,
                'user_id' => $isDecided ? $decider($step)->id : null,
                'note' => $stepStatus === StepStatus::Rejected ? $note : null,
                'decided_at' => $isDecided ? $at->addHours($sort + 2) : null,
            ]);
        }

        $request->save();

        return $request;
    }

    private function documents(Employee $ahmed): void
    {
        $documents = [
            [DocumentCategory::Contract, 'عقد العمل', 'Employment contract', '2022-02-01', null],
            [DocumentCategory::Personal, 'بطاقة الرقم القومي', 'National ID card', '2022-01-05', '2026-12-28'],
            [DocumentCategory::Insurance, 'استمارة التأمينات', 'Social insurance form', '2022-02-15', null],
            [DocumentCategory::Certificate, 'شهادة CMA', 'CMA certificate', '2024-05-20', null],
        ];

        foreach ($documents as $index => [$category, $titleAr, $titleEn, $issued, $expires]) {
            $path = "documents/{$ahmed->id}/demo-{$index}.pdf";
            Storage::disk(EmployeeDocument::Disk)->put($path, $this->placeholderPdf($titleEn));

            $ahmed->documents()->create([
                'category' => $category,
                'title_ar' => $titleAr,
                'title_en' => $titleEn,
                'file' => $path,
                'mime' => 'application/pdf',
                'size' => Storage::disk(EmployeeDocument::Disk)->size($path),
                'issued_at' => $issued,
                'expires_at' => $expires,
                'uploaded_by_type' => EmployeeDocument::UploadedByAdmin,
                'uploaded_by' => $this->users[User::RoleHr]->id,
            ]);
        }
    }

    private function notifications(Employee $ahmed): void
    {
        $texts = [
            [NotificationCategory::Pay, 'تم صرف الراتب', 'Salary paid', 'تم صرف راتب نوفمبر 2026', 'Your November 2026 salary has been paid', '2026-12-01 09:00:00'],
            [NotificationCategory::Requests, 'تمت الموافقة على الطلب', 'Request approved', 'تمت الموافقة على طلب الإذن', 'Your permission request has been approved', '2026-11-09 18:00:00'],
            [NotificationCategory::Attendance, 'تأخير في الحضور', 'Late arrival', 'متبقي لديك 35 دقيقة من رصيد السماح هذا الشهر', 'You have 35 minutes of late allowance left this month', '2026-12-03 09:20:00'],
        ];

        foreach ($texts as [$category, $titleAr, $titleEn, $bodyAr, $bodyEn, $at]) {
            $notification = EmployeeNotification::query()->create([
                'employee_id' => $ahmed->id,
                'category' => $category,
                'title_ar' => $titleAr,
                'title_en' => $titleEn,
                'body_ar' => $bodyAr,
                'body_en' => $bodyEn,
            ]);
            $notification->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }

        EmployeeNotification::query()->create([
            'employee_id' => null,
            'category' => NotificationCategory::General,
            'title_ar' => 'تحديث لائحة العمل',
            'title_en' => 'Company policy updated',
            'body_ar' => 'صدر الإصدار 3 من لائحة العمل الداخلية.',
            'body_en' => 'Version 3 of the company policy has been published.',
            'sent_by' => $this->users[User::RoleHr]->id,
        ]);
    }

    /**
     * A minimal one-page PDF so demo documents can be downloaded.
     */
    private function placeholderPdf(string $title): string
    {
        $text = 'Whiba HR demo document: '.preg_replace('/[^A-Za-z0-9 ]/', '', $title);
        $stream = "BT /F1 18 Tf 72 720 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }
}
