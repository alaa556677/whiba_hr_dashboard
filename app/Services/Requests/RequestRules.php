<?php

namespace App\Services\Requests;

use App\Enums\LoanStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Exceptions\ApiException;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\PayslipItem;
use App\Services\Leaves\LeaveService;
use App\Support\Settings;
use Carbon\CarbonImmutable;

/**
 * Business rules checked when a request is submitted (the field formats are
 * validated before, by the Form Request of each type). Returns the payload
 * completed with the values computed by the server (days, loan snapshot…).
 */
class RequestRules
{
    public function __construct(private LeaveService $leaves) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws ApiException
     */
    public function check(Employee $employee, RequestType $type, array $payload, bool $hasAttachment): array
    {
        return match ($type) {
            RequestType::Leave => $this->leave($employee, $payload, $hasAttachment),
            RequestType::Permission => $this->permission($employee, $payload),
            RequestType::Correction => $this->correction($payload),
            RequestType::Advance => $this->advance($employee, $payload),
            RequestType::EarlyPayment => $this->earlyPayment($employee, $payload),
            RequestType::DeductionAppeal => $this->deductionAppeal($employee, $payload),
            RequestType::Mission, RequestType::Certificate, RequestType::Complaint => $payload,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function leave(Employee $employee, array $payload, bool $hasAttachment): array
    {
        $leaveType = LeaveType::query()->active()->where('code', $payload['leave_type'])->firstOrFail();
        $from = CarbonImmutable::parse($payload['from_date']);
        $to = CarbonImmutable::parse($payload['to_date']);
        $halfDay = (bool) ($payload['half_day'] ?? false) && $leaveType->allows_half_day && $from->isSameDay($to);
        $today = CarbonImmutable::now(Settings::timezone())->startOfDay();

        if ($leaveType->requires_attachment && ! $hasAttachment) {
            throw new ApiException('attachment_required');
        }

        $noticeDays = $leaveType->code === LeaveType::Annual
            ? max($leaveType->min_notice_days, Settings::int('annual_leave_notice_days'))
            : $leaveType->min_notice_days;

        if ($noticeDays > 0 && $from->lessThan($today->addDays($noticeDays))) {
            throw new ApiException('notice_too_short', 422, ['days' => $noticeDays]);
        }

        $days = $this->leaves->countDays($employee, $from, $to, $halfDay);

        if ($days <= 0) {
            throw new ApiException('no_working_days');
        }

        $overlaps = EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', RequestType::Leave)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
            ->get()
            ->contains(fn (EmployeeRequest $other): bool => $other->payloadValue('from_date') <= $to->toDateString()
                && $other->payloadValue('to_date') >= $from->toDateString());

        if ($overlaps) {
            throw new ApiException('overlapping_request');
        }

        if ($leaveType->has_balance) {
            $available = $this->leaves->balance($employee, $leaveType, $from->year)->available_days
                - $this->pendingLeaveDays($employee, $leaveType, $from->year);

            if ($days > $available) {
                throw new ApiException('insufficient_balance', 422, ['available' => max(0, $available)], ['available_days' => max(0, $available)]);
            }
        }

        return array_merge($payload, [
            'half_day' => $halfDay,
            'days' => $days,
            'leave_type_name_ar' => $leaveType->name_ar,
            'leave_type_name_en' => $leaveType->name_en,
        ]);
    }

    private function pendingLeaveDays(Employee $employee, LeaveType $leaveType, int $year): float
    {
        return (float) EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', RequestType::Leave)
            ->where('status', RequestStatus::Pending)
            ->get()
            ->filter(fn (EmployeeRequest $request): bool => $request->payloadValue('leave_type') === $leaveType->code
                && str_starts_with((string) $request->payloadValue('from_date'), (string) $year))
            ->sum(fn (EmployeeRequest $request): float => (float) $request->payloadValue('days'));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function permission(Employee $employee, array $payload): array
    {
        $date = CarbonImmutable::parse($payload['date']);
        $allowed = Settings::int('permissions_per_month');

        if ($this->leaves->permissionsUsedInMonth($employee, $date) >= $allowed) {
            throw new ApiException('permission_limit_reached', 422, ['count' => $allowed]);
        }

        $minutes = $this->minutesBetween($payload['from_time'], $payload['to_time']);
        $maxHours = Settings::float('permission_max_hours');

        if ($minutes <= 0 || $minutes > $maxHours * 60) {
            throw new ApiException('permission_too_long', 422, ['hours' => $maxHours]);
        }

        return array_merge($payload, ['minutes' => $minutes]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function correction(array $payload): array
    {
        $date = CarbonImmutable::parse($payload['date']);
        $deadline = $date->endOfMonth()->addDays(Settings::int('correction_deadline_days'))->endOfDay();

        if (CarbonImmutable::now(Settings::timezone())->greaterThan($deadline)) {
            throw new ApiException('deadline_passed', 422, ['date' => $deadline->toDateString()]);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function advance(Employee $employee, array $payload): array
    {
        $openLoan = $employee->loans()->where('status', LoanStatus::Active)->latest()->first();

        // Allowed, but the approver sees the open advance.
        return array_merge($payload, [
            'monthly_installment' => round((float) $payload['amount'] / (int) $payload['installments'], 2),
            'open_loan_id' => $openLoan?->id,
            'open_loan_remaining' => $openLoan?->remaining_amount,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function earlyPayment(Employee $employee, array $payload): array
    {
        $loan = Loan::query()
            ->where('employee_id', $employee->id)
            ->where('status', LoanStatus::Active)
            ->find($payload['loan_id']);

        if ($loan === null) {
            throw new ApiException('loan_not_found', 404);
        }

        $amount = $payload['mode'] === 'full' ? $loan->remaining_amount : (float) $payload['amount'];

        if ($amount <= 0 || $amount > $loan->remaining_amount) {
            throw new ApiException('amount_exceeds_remaining', 422, ['remaining' => $loan->remaining_amount]);
        }

        return array_merge($payload, ['amount' => round($amount, 2), 'remaining_before' => $loan->remaining_amount]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function deductionAppeal(Employee $employee, array $payload): array
    {
        $item = PayslipItem::query()
            ->whereHas('payslip', fn ($query) => $query->where('employee_id', $employee->id))
            ->find($payload['payslip_item_id']);

        if ($item === null) {
            throw new ApiException('not_found', 404);
        }

        if (! $item->canBeAppealed()) {
            throw new ApiException('not_appealable');
        }

        $alreadyAppealed = EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', RequestType::DeductionAppeal)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
            ->get()
            ->contains(fn (EmployeeRequest $request): bool => (int) $request->payloadValue('payslip_item_id') === $item->id);

        if ($alreadyAppealed) {
            throw new ApiException('duplicate_appeal');
        }

        return array_merge($payload, [
            'item_title_ar' => $item->title_ar,
            'item_title_en' => $item->title_en,
            'item_amount' => $item->amount,
        ]);
    }

    private function minutesBetween(string $from, string $to): int
    {
        $start = CarbonImmutable::createFromFormat('H:i', substr($from, 0, 5));
        $end = CarbonImmutable::createFromFormat('H:i', substr($to, 0, 5));

        return (int) $start->diffInMinutes($end);
    }
}
