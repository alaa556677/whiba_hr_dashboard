<?php

namespace App\Services\Payroll;

use App\Enums\IncentiveType;
use App\Enums\ItemStatus;
use App\Enums\NotificationCategory;
use App\Enums\PayrollStatus;
use App\Enums\PayslipItemCategory;
use App\Enums\PayslipItemKind;
use App\Jobs\GeneratePayslipPdf;
use App\Models\AttendanceRecord;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\Incentive;
use App\Models\LoanInstallment;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Payroll generation, approval and payment (spec 4.6).
 */
class PayrollService
{
    public function __construct(
        private TaxCalculator $tax,
        private LoanService $loans,
        private NotificationService $notifications,
    ) {}

    public function periodFor(int $year, int $month): PayrollPeriod
    {
        $payDay = min(max(1, Settings::int('pay_day')), 28);

        return PayrollPeriod::query()->firstOrCreate(
            ['year' => $year, 'month' => $month],
            [
                // Pay day of the following month by default (e.g. September salary paid on 1 October).
                'pay_date' => CarbonImmutable::create($year, $month, 1)->addMonth()->setDay($payDay)->toDateString(),
                'status' => PayrollStatus::Draft,
            ],
        );
    }

    /**
     * Build (or rebuild) the payslip of every active employee. Items added by hand are kept.
     *
     * @return int Payslips generated
     */
    public function generate(PayrollPeriod $period, ?User $user = null): int
    {
        if ($period->isLocked()) {
            throw new RuntimeException('This payroll period is locked.');
        }

        $count = 0;

        DB::transaction(function () use ($period, $user, &$count): void {
            Employee::query()->active()->each(function (Employee $employee) use ($period, &$count): void {
                $this->generateFor($period, $employee);
                $count++;
            });

            $period->fill([
                'status' => PayrollStatus::InPreparation,
                'generated_by' => $user?->id,
                'generated_at' => now(),
            ])->save();
        });

        return $count;
    }

    public function generateFor(PayrollPeriod $period, Employee $employee): Payslip
    {
        $payslip = Payslip::query()->firstOrNew([
            'payroll_period_id' => $period->id,
            'employee_id' => $employee->id,
        ]);

        $payslip->fill([
            'payment_method' => $employee->payment_method,
            'bank_account_last4' => $employee->bank_account_last4,
            'status' => PayrollStatus::InPreparation,
        ])->save();

        $payslip->items()->where('is_manual', false)->delete();

        $manualItems = $payslip->items()->where('is_manual', true)->get()->toArray();
        $installmentMorph = (new LoanInstallment)->getMorphClass();

        foreach ($this->buildItems($employee, $period->firstDay(), $manualItems) as $item) {
            $created = $payslip->items()->create($item);

            if ($created->category === PayslipItemCategory::Installment && $created->source_type === $installmentMorph) {
                LoanInstallment::query()->whereKey($created->source_id)->update(['payslip_item_id' => $created->id]);
            }
        }

        $payslip->recalculate();

        return $payslip;
    }

    /**
     * A live estimate of a month's pay, without saving anything ("Expected net pay").
     *
     * @return array{earnings_total: float, deductions_total: float, net: float}
     */
    public function estimate(Employee $employee, CarbonImmutable $month): array
    {
        $items = collect($this->buildItems($employee, $month->startOfMonth()));
        $earnings = round((float) $items->where('kind', PayslipItemKind::Earning)->sum('amount'), 2);
        $deductions = round((float) $items->where('kind', PayslipItemKind::Deduction)->sum('amount'), 2);

        return ['earnings_total' => $earnings, 'deductions_total' => $deductions, 'net' => round($earnings - $deductions, 2)];
    }

    /**
     * Every automatic item of a payslip.
     *
     * @param  array<int, array<string, mixed>>  $manualItems  Items already added by hand (counted for tax)
     * @return list<array<string, mixed>>
     */
    public function buildItems(Employee $employee, CarbonImmutable $month, array $manualItems = []): array
    {
        $month = $month->startOfMonth();
        $items = [];

        // Earnings
        $items[] = $this->item(PayslipItemCategory::Salary, 'basic_salary', 'الراتب الأساسي', 'Basic salary', (float) $employee->basic_salary);

        foreach ($employee->allowanceItems() as $allowance) {
            $items[] = $this->item(PayslipItemCategory::Allowance, $allowance['code'], $allowance['name_ar'], $allowance['name_en'], $allowance['amount']);
        }

        Incentive::query()
            ->with('approver')
            ->approved()
            ->where('employee_id', $employee->id)
            ->whereDate('month', $month->toDateString())
            ->get()
            ->each(function (Incentive $incentive) use (&$items): void {
                $approvedBy = $incentive->approved_by_name ?? $incentive->approver?->name;
                $date = $incentive->approved_at?->toDateString();

                $items[] = $this->item(
                    $incentive->type === IncentiveType::Incentive ? PayslipItemCategory::Incentive : PayslipItemCategory::Bonus,
                    $incentive->type->value,
                    $incentive->title_ar,
                    $incentive->title_en,
                    $incentive->amount,
                    descriptionAr: trim("اعتمدها {$approvedBy} · {$date}", ' ·'),
                    descriptionEn: trim("Approved by {$approvedBy} · {$date}", ' ·'),
                    source: $incentive,
                    approvedBy: $incentive->approved_by,
                    approvedAt: $incentive->approved_at?->toDateTimeString(),
                );
            });

        $overtimeMinutes = (int) AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $month->toDateString())
            ->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->sum('overtime_minutes');

        if ($overtimeMinutes > 0) {
            $hours = round($overtimeMinutes / 60, 2);
            $rate = $this->overtimeHourRate($employee);
            $items[] = $this->item(PayslipItemCategory::Overtime, 'overtime', 'ساعات إضافية', 'Overtime', round($hours * $rate, 2),
                descriptionAr: "{$hours} ساعة × {$rate}", descriptionEn: "{$hours} h × {$rate}", quantity: $hours, rate: $rate);
        }

        // Legal deductions
        $insurance = round((float) $employee->insured_wage * Settings::float('social_insurance_employee_percent') / 100, 2);
        if ($insurance > 0) {
            $items[] = $this->item(PayslipItemCategory::Legal, 'social_insurance', 'التأمينات الاجتماعية', 'Social insurance', $insurance);
        }

        $grossEarnings = collect([...$items, ...$manualItems])
            ->filter(fn (array $item): bool => ($item['kind'] instanceof PayslipItemKind ? $item['kind'] : PayslipItemKind::from($item['kind'])) === PayslipItemKind::Earning)
            ->sum('amount');

        $incomeTax = $this->tax->monthlyTax($grossEarnings - $insurance);
        if ($incomeTax > 0) {
            $items[] = $this->item(PayslipItemCategory::Legal, 'income_tax', 'ضريبة كسب العمل', 'Income tax', $incomeTax);
        }

        // Loan installment
        $installment = $this->loans->installmentFor($employee, $month);
        if ($installment !== null) {
            $items[] = $this->item(PayslipItemCategory::Installment, 'loan_installment', 'قسط السلفة', 'Advance installment', $installment->amount,
                descriptionAr: "القسط {$installment->number} من {$installment->loan->installments_count}",
                descriptionEn: "Installment {$installment->number} of {$installment->loan->installments_count}",
                source: $installment);
        }

        // Penalties, manual deductions and unpaid leave
        Deduction::query()
            ->active()
            ->where('employee_id', $employee->id)
            ->whereDate('month', $month->toDateString())
            ->where('amount', '>', 0)
            ->get()
            ->each(function (Deduction $deduction) use (&$items): void {
                $items[] = $this->item(
                    $deduction->category->value === 'unpaid_leave' ? PayslipItemCategory::UnpaidLeave : PayslipItemCategory::Penalty,
                    $deduction->category->value,
                    $deduction->title_ar,
                    $deduction->title_en,
                    $deduction->amount,
                    descriptionAr: $deduction->description_ar,
                    descriptionEn: $deduction->description_en,
                    source: $deduction,
                    appealable: $deduction->is_appealable,
                );
            });

        return $items;
    }

    public function overtimeHourRate(Employee $employee): float
    {
        $fixed = Settings::float('overtime_hour_rate');

        if ($fixed > 0) {
            return round($fixed, 2);
        }

        $dailyHours = max(1, ($employee->shift?->durationMinutes() ?? 480) / 60);
        $hourly = (float) $employee->basic_salary / max(1, Settings::int('salary_days_per_month')) / $dailyHours;

        return round($hourly * Settings::float('overtime_multiplier'), 2);
    }

    public function approve(PayrollPeriod $period, User $user): void
    {
        if ($period->status !== PayrollStatus::InPreparation) {
            throw new RuntimeException('Only a period in preparation can be approved.');
        }

        DB::transaction(function () use ($period, $user): void {
            $period->fill(['status' => PayrollStatus::Approved, 'approved_by' => $user->id, 'approved_at' => now()])->save();
            $period->payslips()->update(['status' => PayrollStatus::Approved]);
        });

        $period->payslips()->pluck('id')->each(fn (int $id) => GeneratePayslipPdf::dispatch($id));
    }

    /**
     * Payday: payslips become paid, their loan installments are settled and every employee is notified.
     */
    public function markPaid(PayrollPeriod $period): void
    {
        if ($period->status !== PayrollStatus::Approved) {
            throw new RuntimeException('Only an approved period can be marked as paid.');
        }

        DB::transaction(function () use ($period): void {
            $period->fill(['status' => PayrollStatus::Paid, 'paid_at' => now()])->save();
            $period->payslips()->update(['status' => PayrollStatus::Paid]);

            $installmentIds = $period->payslips()
                ->join('payslip_items', 'payslip_items.payslip_id', '=', 'payslips.id')
                ->where('payslip_items.category', PayslipItemCategory::Installment->value)
                ->where('payslip_items.status', ItemStatus::Active->value)
                ->where('payslip_items.source_type', (new LoanInstallment)->getMorphClass())
                ->pluck('payslip_items.source_id');

            LoanInstallment::query()->with('loan')->whereIn('id', $installmentIds)->get()
                ->each(fn (LoanInstallment $installment) => $this->loans->markInstallmentPaid($installment));
        });

        $period->payslips()->with('employee')->each(function (Payslip $payslip) use ($period): void {
            $this->notifications->notify($payslip->employee, NotificationCategory::Pay, 'payday', [
                'month' => [
                    'ar' => $period->firstDay()->locale('ar')->translatedFormat('F Y'),
                    'en' => $period->firstDay()->locale('en')->translatedFormat('F Y'),
                ],
                'net' => number_format($payslip->net, 2),
                'currency' => Settings::currency(),
            ], ['payslip_id' => $payslip->id, 'year' => $period->year, 'month' => $period->month]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function item(
        PayslipItemCategory $category,
        string $code,
        string $titleAr,
        string $titleEn,
        float $amount,
        ?string $descriptionAr = null,
        ?string $descriptionEn = null,
        ?float $quantity = null,
        ?float $rate = null,
        ?object $source = null,
        bool $appealable = false,
        ?int $approvedBy = null,
        ?string $approvedAt = null,
    ): array {
        return [
            'kind' => $category->kind(),
            'category' => $category,
            'code' => $code,
            'title_ar' => $titleAr,
            'title_en' => $titleEn,
            'description_ar' => $descriptionAr,
            'description_en' => $descriptionEn,
            'amount' => round($amount, 2),
            'quantity' => $quantity,
            'rate' => $rate,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'approved_by' => $approvedBy,
            'approved_at' => $approvedAt,
            'is_appealable' => $appealable,
            'is_manual' => false,
            'status' => ItemStatus::Active,
        ];
    }
}
