<?php

namespace App\Services\Requests;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\IncentiveType;
use App\Enums\ItemStatus;
use App\Enums\RequestType;
use App\Models\AttendanceRecord;
use App\Models\Deduction;
use App\Models\EmployeeRequest;
use App\Models\Incentive;
use App\Models\Loan;
use App\Models\PayslipItem;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Leaves\LeaveService;
use App\Services\Payroll\LoanService;
use App\Services\Pdf\CertificatePdf;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * What happens when a request is finally approved (spec 4.5, "On final approval").
 */
class RequestEffects
{
    public function __construct(
        private LeaveService $leaves,
        private LoanService $loans,
        private AttendanceCalculator $calculator,
        private CertificatePdf $certificates,
    ) {}

    public function apply(EmployeeRequest $request): void
    {
        match ($request->type) {
            RequestType::Leave => $this->leaves->applyApprovedLeave($request),
            RequestType::Permission => $this->recomputeDays($request),
            RequestType::Mission => $this->mission($request),
            RequestType::Correction => $this->correction($request),
            RequestType::Certificate => $this->certificate($request),
            RequestType::Advance => $this->loans->createFromRequest($request),
            RequestType::EarlyPayment => $this->earlyPayment($request),
            RequestType::DeductionAppeal => $this->deductionAppeal($request),
            RequestType::Complaint => null,
        };
    }

    private function mission(EmployeeRequest $request): void
    {
        if ($request->payloadValue('mission_type') === 'external') {
            $from = CarbonImmutable::parse($request->payloadValue('date'));
            $to = CarbonImmutable::parse($request->payloadValue('end_date') ?: $request->payloadValue('date'));

            foreach (CarbonPeriod::create($from, $to) as $date) {
                $record = AttendanceRecord::query()
                    ->where('employee_id', $request->employee_id)
                    ->whereDate('date', $date->toDateString())
                    ->first()
                    ?? new AttendanceRecord(['employee_id' => $request->employee_id, 'date' => $date->toDateString()]);

                if ($record->check_in_at === null) {
                    $record->fill(['shift_id' => $request->employee->shift_id, 'status' => AttendanceStatus::Mission])->save();
                }
            }
        }

        $this->recomputeDays($request);
    }

    /**
     * Excuse late / early minutes on the days already recorded.
     */
    private function recomputeDays(EmployeeRequest $request): void
    {
        $from = (string) $request->payloadValue('date');
        $to = (string) ($request->payloadValue('end_date') ?: $from);

        AttendanceRecord::query()
            ->where('employee_id', $request->employee_id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->whereNotNull('check_in_at')
            ->get()
            ->each(fn (AttendanceRecord $record) => $this->calculator->recompute($record));
    }

    /**
     * Write the missing punch into the day (method = correction) and recompute it.
     */
    private function correction(EmployeeRequest $request): void
    {
        $employee = $request->employee;
        $date = (string) $request->payloadValue('date');

        $record = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $date)
            ->first()
            ?? new AttendanceRecord(['employee_id' => $employee->id, 'date' => $date, 'shift_id' => $employee->shift_id]);

        $timezone = $record->checkInSite?->timezone ?? Settings::timezone();
        $time = CarbonImmutable::parse("{$date} ".substr((string) $request->payloadValue('actual_time'), 0, 5), $timezone)->utc();

        if ($request->payloadValue('missing_punch') === 'check_in') {
            $record->fill(['check_in_at' => $time, 'check_in_method' => AttendanceMethod::Correction]);
        } else {
            $record->fill(['check_out_at' => $time, 'check_out_method' => AttendanceMethod::Correction]);
        }

        $record->notes = trim(($record->notes ? $record->notes."\n" : '').__('backoffice.attendance.corrected_by_request', ['id' => $request->id], 'ar'));
        $record->closed_at = null;
        $this->calculator->recompute($record);
    }

    /**
     * Certificates as PDF are generated right away; stamped copies wait for HR to mark them ready.
     */
    private function certificate(EmployeeRequest $request): void
    {
        if ($request->payloadValue('delivery') !== 'pdf') {
            return;
        }

        $path = $request->result_file ?? $this->certificates->store($request);
        app(RequestService::class)->complete($request, $path);
    }

    private function earlyPayment(EmployeeRequest $request): void
    {
        $loan = Loan::query()->findOrFail($request->payloadValue('loan_id'));
        $amount = $request->payloadValue('mode') === 'full' ? $loan->remaining_amount : (float) $request->payloadValue('amount');

        $this->loans->earlyPayment($loan, $amount, (string) $request->payloadValue('method'));
    }

    /**
     * Accepted appeal: cancel the deduction while the payroll can change, otherwise refund it next month.
     */
    private function deductionAppeal(EmployeeRequest $request): void
    {
        $item = PayslipItem::query()->with('payslip.period')->findOrFail($request->payloadValue('payslip_item_id'));

        if (! $item->payslip->period->isLocked()) {
            $item->update(['status' => ItemStatus::Cancelled]);
            $item->payslip->recalculate();

            if ($item->source instanceof Deduction) {
                $item->source->update(['status' => ItemStatus::Cancelled]);
            }

            return;
        }

        Incentive::query()->create([
            'employee_id' => $request->employee_id,
            'type' => IncentiveType::Refund,
            'title_ar' => 'استرداد خصم: '.$item->title_ar,
            'title_en' => 'Deduction refund: '.$item->title_en,
            'amount' => $item->amount,
            'month' => CarbonImmutable::now()->startOfMonth()->addMonth()->toDateString(),
            'approved_by' => $request->decided_by,
            'approved_at' => now(),
            'source_type' => $request->getMorphClass(),
            'source_id' => $request->id,
        ]);
    }
}
