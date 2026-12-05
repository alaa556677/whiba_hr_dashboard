<?php

namespace App\Exports;

use App\Enums\PaymentMethod;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Support\Settings;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Bank transfer sheet of a payroll month (spec 7.10): one line per employee paid by bank transfer.
 */
class BankSheetExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function __construct(private PayrollPeriod $period) {}

    public function title(): string
    {
        return sprintf('%d-%02d', $this->period->year, $this->period->month);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [__('Code'), __('Employee'), __('National ID'), __('Bank name'), __('Account last 4 digits'), __('Net'), __('Currency')];
    }

    /**
     * @return list<list<string|float>>
     */
    public function array(): array
    {
        $currency = Settings::currency();

        return $this->period->payslips()
            ->with('employee')
            ->where('payment_method', PaymentMethod::BankTransfer)
            ->get()
            ->sortBy(fn (Payslip $payslip): string => (string) $payslip->employee?->employee_code)
            ->map(fn (Payslip $payslip): array => [
                (string) $payslip->employee?->employee_code,
                (string) $payslip->employee?->full_name,
                (string) $payslip->employee?->national_id,
                (string) $payslip->employee?->bank_name,
                (string) $payslip->bank_account_last4,
                round((float) $payslip->net, 2),
                $currency,
            ])
            ->values()
            ->all();
    }
}
