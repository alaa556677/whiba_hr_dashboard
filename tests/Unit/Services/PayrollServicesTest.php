<?php

use App\Enums\InstallmentStatus;
use App\Enums\LoanStatus;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\PayslipItem;
use App\Services\Payroll\LoanService;
use App\Services\Payroll\PayrollService;
use App\Services\Payroll\TaxCalculator;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Cairo'));
    seedReferenceData();
});

describe('TaxCalculator', function () {
    it('taxes the annualized income bracket by bracket', function (float $monthly, float $expected) {
        expect(app(TaxCalculator::class)->monthlyTax($monthly))->toBe($expected);
    })->with([
        'under the exemption' => [3000, 0.0],
        'exactly the exemption' => [40000 / 12, 0.0],
        'first taxed bracket' => [4000, 66.67],
        'second bracket' => [5000, 187.5],
        'several brackets' => [10000, 1145.83],
        'negative income' => [-500, 0.0],
    ]);
});

describe('LoanService', function () {
    it('creates a schedule whose last installment absorbs the rounding', function () {
        $loan = app(LoanService::class)->create(Employee::factory()->create(), 1000, 3, CarbonImmutable::parse('2027-01-01'));

        expect($loan->installments()->orderBy('number')->pluck('amount')->map(fn ($amount) => (float) $amount)->all())->toBe([333.33, 333.33, 333.34])
            ->and($loan->installments()->where('status', InstallmentStatus::Current)->value('number'))->toBe(1);
    });

    it('rejects an empty loan', function () {
        app(LoanService::class)->create(Employee::factory()->create(), 0, 3, CarbonImmutable::now());
    })->throws(InvalidArgumentException::class);

    it('settles the last installments first on an early payment', function () {
        $service = app(LoanService::class);
        $loan = $service->create(Employee::factory()->create(), 3000, 3, CarbonImmutable::parse('2027-01-01'));

        $loan = $service->earlyPayment($loan, 1500, 'cash');

        expect($loan->remaining_amount)->toEqual(1500)
            ->and($loan->installments()->where('number', 3)->value('status'))->toBe(InstallmentStatus::Paid)
            ->and($loan->installments()->where('status', '!=', InstallmentStatus::Paid)->sum('amount'))->toEqual(1500);
    });

    it('adds a next-pay early payment to the next installment', function () {
        $service = app(LoanService::class);
        $loan = $service->create(Employee::factory()->create(), 3000, 3, CarbonImmutable::parse('2027-01-01'));

        $service->earlyPayment($loan, 1000, 'next_pay');

        expect($loan->installments()->orderBy('number')->pluck('amount')->map(fn ($amount) => (float) $amount)->all())->toBe([2000.0, 1000.0]);
    });

    it('closes a loan and drops the open installments', function () {
        $service = app(LoanService::class);
        $loan = $service->create(Employee::factory()->create(), 3000, 3, CarbonImmutable::parse('2027-01-01'));

        $service->close($loan);

        expect($loan->fresh())->status->toBe(LoanStatus::Closed)->remaining_amount->toEqual(0)
            ->and($loan->installments()->count())->toBe(0);
    });
});

describe('PayrollService', function () {
    it('builds a payslip from salary, allowances, insurance, tax, installment and penalties', function () {
        $employee = Employee::factory()->create([
            'basic_salary' => 10000,
            'allowances' => [['code' => 'transport', 'name_en' => 'Transport', 'amount' => 1000]],
            'insured_wage' => 4000,
        ]);
        app(LoanService::class)->create($employee, 3000, 3, CarbonImmutable::parse('2026-11-01'));
        Deduction::factory()->for($employee)->create(['month' => '2026-11-01', 'amount' => 100]);
        $period = app(PayrollService::class)->periodFor(2026, 11);

        $payslip = app(PayrollService::class)->generateFor($period, $employee);

        // Tax: (11,000 − 440) × 12 = 126,720 → 0 + 1,500 + 2,250 + 11,344 = 15,094 / 12.
        expect($payslip->items()->pluck('amount', 'code')->map(fn ($amount) => (float) $amount)->all())->toMatchArray([
            'basic_salary' => 10000.0,
            'transport' => 1000.0,
            'social_insurance' => 440.0,
            'income_tax' => 1257.83,
            'loan_installment' => 1000.0,
        ])
            ->and((float) $payslip->earnings_total)->toBe(11000.0)
            ->and((float) $payslip->net)->toBe(11000 - 440 - 1257.83 - 1000 - 100);
    });

    it('keeps manual items when the payslip is rebuilt', function () {
        $employee = Employee::factory()->create();
        $period = app(PayrollService::class)->periodFor(2026, 11);
        $payslip = app(PayrollService::class)->generateFor($period, $employee);
        PayslipItem::factory()->for($payslip)->create(['code' => 'manual_bonus', 'amount' => 250, 'is_manual' => true]);

        $payslip = app(PayrollService::class)->generateFor($period, $employee);

        expect($payslip->items()->where('code', 'manual_bonus')->exists())->toBeTrue()
            ->and($payslip->items()->where('code', 'basic_salary')->count())->toBe(1);
    });

    it('sets the pay day of the following month for a new period', function () {
        expect(app(PayrollService::class)->periodFor(2026, 12)->pay_date->toDateString())->toBe('2027-01-01');
    });

    it('refuses to approve a draft period', function () {
        app(PayrollService::class)->approve(PayrollPeriod::factory()->create(), dashboardUser());
    })->throws(RuntimeException::class);
});
