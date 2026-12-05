<?php

namespace App\Services\Payroll;

use App\Enums\InstallmentStatus;
use App\Enums\LoanStatus;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Loan;
use App\Models\LoanInstallment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Advances (loans) and their installment schedule (spec 4.7).
 */
class LoanService
{
    /**
     * Create the loan and its schedule when an advance request is finally approved.
     * The first installment is deducted from next month's pay.
     */
    public function createFromRequest(EmployeeRequest $request): Loan
    {
        return $this->create(
            $request->employee,
            (float) $request->payloadValue('amount'),
            (int) $request->payloadValue('installments'),
            CarbonImmutable::now()->startOfMonth()->addMonth(),
            (string) $request->payloadValue('reason'),
            $request,
        );
    }

    public function create(Employee $employee, float $amount, int $installmentsCount, CarbonImmutable $startMonth, ?string $reason = null, ?EmployeeRequest $request = null): Loan
    {
        if ($amount <= 0 || $installmentsCount < 1) {
            throw new InvalidArgumentException('A loan needs a positive amount and at least one installment.');
        }

        return DB::transaction(function () use ($employee, $amount, $installmentsCount, $startMonth, $reason, $request): Loan {
            $monthly = round($amount / $installmentsCount, 2);

            $loan = Loan::query()->create([
                'employee_id' => $employee->id,
                'request_id' => $request?->id,
                'amount' => $amount,
                'installments_count' => $installmentsCount,
                'monthly_installment' => $monthly,
                'start_month' => $startMonth->startOfMonth()->toDateString(),
                'reason' => $reason,
                'status' => LoanStatus::Active,
                'paid_amount' => 0,
                'remaining_amount' => $amount,
            ]);

            for ($number = 1; $number <= $installmentsCount; $number++) {
                // The last installment absorbs the rounding difference.
                $installmentAmount = $number === $installmentsCount
                    ? round($amount - $monthly * ($installmentsCount - 1), 2)
                    : $monthly;

                $loan->installments()->create([
                    'number' => $number,
                    'month' => $startMonth->startOfMonth()->addMonths($number - 1)->toDateString(),
                    'amount' => $installmentAmount,
                    'status' => $number === 1 ? InstallmentStatus::Current : InstallmentStatus::Upcoming,
                ]);
            }

            return $loan;
        });
    }

    /**
     * The installment due in a given month, if any.
     */
    public function installmentFor(Employee $employee, CarbonImmutable $month): ?LoanInstallment
    {
        return LoanInstallment::query()
            ->whereHas('loan', fn ($query) => $query->where('employee_id', $employee->id)->where('status', LoanStatus::Active))
            ->whereDate('month', $month->startOfMonth()->toDateString())
            ->where('status', '!=', InstallmentStatus::Paid)
            ->first();
    }

    /**
     * Early payment. Paid now (bank transfer / cash) settles the last installments first,
     * which shortens the schedule. "next_pay" adds the amount to the next installment
     * and removes it from the end of the schedule.
     */
    public function earlyPayment(Loan $loan, float $amount, string $method): Loan
    {
        return DB::transaction(function () use ($loan, $amount, $method): Loan {
            $amount = round(min($amount, $loan->remaining_amount), 2);
            $open = $loan->installments()->where('status', '!=', InstallmentStatus::Paid)->reorder('number', 'desc')->get();

            if ($method === 'next_pay') {
                $next = $open->sortBy('number')->first();
                $remaining = $amount;

                foreach ($open as $installment) {
                    if ($remaining <= 0 || $installment->is($next)) {
                        continue;
                    }
                    $take = min($remaining, $installment->amount);
                    $remaining = round($remaining - $take, 2);
                    $installment->amount = round($installment->amount - $take, 2);
                    $installment->amount <= 0 ? $installment->delete() : $installment->save();
                }

                if ($next !== null) {
                    $next->amount = round($next->amount + ($amount - $remaining), 2);
                    $next->save();
                }
            } else {
                $remaining = $amount;

                foreach ($open as $installment) {
                    if ($remaining <= 0) {
                        break;
                    }

                    if ($remaining >= $installment->amount) {
                        $remaining = round($remaining - $installment->amount, 2);
                        $installment->fill(['status' => InstallmentStatus::Paid, 'paid_at' => now(), 'paid_method' => $method])->save();

                        continue;
                    }

                    // Split a partially paid installment into a paid part and an open part.
                    $installment->amount = round($installment->amount - $remaining, 2);
                    $installment->save();
                    $loan->installments()->create([
                        'number' => $installment->number,
                        'month' => $installment->month,
                        'amount' => $remaining,
                        'status' => InstallmentStatus::Paid,
                        'paid_at' => now(),
                        'paid_method' => $method,
                    ]);
                    $remaining = 0;
                }
            }

            $loan->refreshTotals();
            $this->refreshCurrentInstallment($loan);

            return $loan->fresh();
        });
    }

    /**
     * Mark an installment paid by payroll and move "current" to the next one.
     */
    public function markInstallmentPaid(LoanInstallment $installment): void
    {
        $installment->fill(['status' => InstallmentStatus::Paid, 'paid_at' => now(), 'paid_method' => 'payroll'])->save();

        $loan = $installment->loan;
        $loan->refreshTotals();
        $this->refreshCurrentInstallment($loan);
    }

    public function close(Loan $loan): void
    {
        $loan->installments()->where('status', '!=', InstallmentStatus::Paid)->delete();
        $loan->forceFill(['status' => LoanStatus::Closed, 'remaining_amount' => 0])->save();
    }

    private function refreshCurrentInstallment(Loan $loan): void
    {
        $open = $loan->installments()->where('status', '!=', InstallmentStatus::Paid)->orderBy('month')->orderBy('number')->get();

        foreach ($open as $index => $installment) {
            $status = $index === 0 ? InstallmentStatus::Current : InstallmentStatus::Upcoming;

            if ($installment->status !== $status) {
                $installment->update(['status' => $status]);
            }
        }
    }
}
