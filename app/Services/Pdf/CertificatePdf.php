<?php

namespace App\Services\Pdf;

use App\Models\EmployeeRequest;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;

/**
 * Generates the employment / salary certificate of a certificate request.
 */
class CertificatePdf
{
    public function __construct(private PdfRenderer $renderer) {}

    public function store(EmployeeRequest $request): string
    {
        $request->loadMissing(['employee.jobTitle', 'employee.department']);
        $locale = $request->payloadValue('language') === 'en' ? 'en' : 'ar';
        $employee = $request->employee;

        $pdf = $this->renderer->render('pdf.certificate', [
            'request' => $request,
            'employee' => $employee,
            'company' => Settings::get('company_name_'.$locale),
            'currency' => Settings::currency(),
            'gross' => round((float) $employee->basic_salary + $employee->allowancesTotal(), 2),
        ], $locale);

        $path = "certificates/{$request->id}-{$employee->employee_code}.pdf";
        Storage::disk('local')->put($path, $pdf);

        return $path;
    }
}
