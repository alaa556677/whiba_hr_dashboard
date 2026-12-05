<?php

namespace App\Services\Pdf;

use App\Enums\PayslipItemKind;
use App\Models\Payslip;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;

class PayslipPdf
{
    public function __construct(private PdfRenderer $renderer) {}

    public function render(Payslip $payslip, string $locale): string
    {
        $payslip->loadMissing(['period', 'employee.jobTitle', 'employee.department', 'activeItems']);

        return $this->renderer->render('pdf.payslip', [
            'payslip' => $payslip,
            'employee' => $payslip->employee,
            'period' => $payslip->period,
            'earnings' => $payslip->activeItems->where('kind', PayslipItemKind::Earning)->values(),
            'deductions' => $payslip->activeItems->where('kind', PayslipItemKind::Deduction)->values(),
            'currency' => Settings::currency(),
            'company' => Settings::get('company_name_'.$locale),
        ], $locale);
    }

    /**
     * Render and store the PDF (Arabic and English), returning the Arabic file path.
     */
    public function store(Payslip $payslip): string
    {
        $base = sprintf('payslips/%d-%02d/%s', $payslip->period->year, $payslip->period->month, $payslip->employee->employee_code);

        foreach (['ar', 'en'] as $locale) {
            Storage::disk('local')->put("{$base}-{$locale}.pdf", $this->render($payslip, $locale));
        }

        $payslip->forceFill(['pdf_path' => "{$base}-ar.pdf"])->save();

        return "{$base}-ar.pdf";
    }

    public function storedPath(Payslip $payslip, string $locale): ?string
    {
        if ($payslip->pdf_path === null) {
            return null;
        }

        $path = str_replace('-ar.pdf', "-{$locale}.pdf", $payslip->pdf_path);

        return Storage::disk('local')->exists($path) ? $path : null;
    }
}
