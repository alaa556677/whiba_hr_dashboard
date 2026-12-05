<?php

namespace App\Jobs;

use App\Models\Payslip;
use App\Services\Pdf\PayslipPdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GeneratePayslipPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $payslipId) {}

    public function handle(PayslipPdf $pdf): void
    {
        $payslip = Payslip::query()->with(['period', 'employee'])->find($this->payslipId);

        if ($payslip !== null) {
            $pdf->store($payslip);
        }
    }
}
