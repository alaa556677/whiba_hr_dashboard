<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\EmployeeDocument;
use App\Models\EmployeeRequest;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Services\Pdf\PayslipPdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Private files opened from the dashboard (all files live on the private "local" disk).
 */
class DownloadController extends Controller
{
    public function payslip(Payslip $payslip, string $locale, PayslipPdf $pdf): Response
    {
        Gate::authorize('view', $payslip);
        $locale = $locale === 'en' ? 'en' : 'ar';

        return response($pdf->render($payslip, $locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="payslip-%s-%d-%02d-%s.pdf"', $payslip->employee->employee_code, $payslip->period->year, $payslip->period->month, $locale),
        ]);
    }

    /**
     * Every payslip of a period as PDFs in one zip.
     */
    public function payslipsZip(PayrollPeriod $period, PayslipPdf $pdf): BinaryFileResponse
    {
        Gate::authorize('export', Payslip::class);

        $path = storage_path('app/private/tmp/payslips-'.$period->year.'-'.$period->month.'-'.uniqid().'.zip');
        @mkdir(dirname($path), 0775, true);

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $period->payslips()->with(['employee', 'period'])->each(function (Payslip $payslip) use ($zip, $pdf): void {
            $zip->addFromString($payslip->employee->employee_code.'-ar.pdf', $pdf->render($payslip, 'ar'));
            $zip->addFromString($payslip->employee->employee_code.'-en.pdf', $pdf->render($payslip, 'en'));
        });

        $zip->close();

        return response()->download($path, sprintf('payslips-%d-%02d.zip', $period->year, $period->month))->deleteFileAfterSend();
    }

    public function document(EmployeeDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document);
        abort_unless(Storage::disk(EmployeeDocument::Disk)->exists($document->file), 404);

        return Storage::disk(EmployeeDocument::Disk)->response($document->file);
    }

    public function requestFile(EmployeeRequest $employeeRequest, int $index): StreamedResponse
    {
        Gate::authorize('view', $employeeRequest);
        $file = ($employeeRequest->attachments ?? [])[$index] ?? abort(404);

        return Storage::disk('local')->response($file['path'], $file['name'] ?? null);
    }

    public function requestResult(EmployeeRequest $employeeRequest): StreamedResponse
    {
        Gate::authorize('view', $employeeRequest);
        abort_if($employeeRequest->result_file === null, 404);

        return Storage::disk('local')->response($employeeRequest->result_file);
    }
}
