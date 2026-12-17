<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\QrMode;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSite;
use App\Services\Attendance\QrCodeService;
use App\Services\Pdf\PdfRenderer;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * Full-screen QR page shown on a screen / tablet at the door (spec 5).
 * A rotating site shows a new signed code every qr_rotation_seconds.
 */
class KioskController extends Controller
{
    public function __construct(private QrCodeService $qrCodes) {}

    public function show(AttendanceSite $site): View
    {
        Gate::authorize('view', $site);

        return $this->kiosk($site, route('dashboard.sites.qr.code', $site));
    }

    public function code(AttendanceSite $site): JsonResponse
    {
        Gate::authorize('view', $site);

        return $this->codeResponse($site);
    }

    /**
     * Public signed URL for a tablet without a dashboard login.
     */
    public function publicShow(Request $request, AttendanceSite $site): View
    {
        abort_unless((int) $request->query('v') === $site->qr_version, 403);

        return $this->kiosk($site, URL::signedRoute('kiosk.code', ['site' => $site->uuid, 'v' => $site->qr_version]));
    }

    public function publicCode(Request $request, AttendanceSite $site): JsonResponse
    {
        abort_unless((int) $request->query('v') === $site->qr_version, 403);

        return $this->codeResponse($site);
    }

    public function staticPng(AttendanceSite $site): Response
    {
        Gate::authorize('view', $site);

        return response($this->qrCodes->png($this->staticContent($site), 900), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="qr-'.str($site->name_en)->slug().'-v'.$site->qr_version.'.png"',
        ]);
    }

    public function staticPdf(AttendanceSite $site, PdfRenderer $pdf): Response
    {
        Gate::authorize('view', $site);

        $content = $pdf->render('pdf.static-qr', [
            'site' => $site,
            'qr' => 'data:image/png;base64,'.base64_encode($this->qrCodes->png($this->staticContent($site), 700)),
            'company' => Settings::get('company_name_ar'),
        ], 'ar');

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="qr-'.str($site->name_en)->slug().'-v'.$site->qr_version.'.pdf"',
        ]);
    }

    private function kiosk(AttendanceSite $site, string $codeUrl): View
    {
        $logo = Settings::get('company_logo');

        /** @var FilesystemAdapter $publicDisk */
        $publicDisk = Storage::disk('public');

        return view('kiosk', [
            'site' => $site,
            'codeUrl' => $codeUrl,
            'refreshSeconds' => $site->qr_mode === QrMode::Static ? 3600 : max(5, $site->qr_rotation_seconds),
            'company' => Settings::get('company_name_ar'),
            'companyEn' => Settings::get('company_name_en'),
            'logo' => $logo ? $publicDisk->url($logo) : null,
            'initialSvg' => $this->qrCodes->svg($this->qrCodes->content($site)),
        ]);
    }

    private function codeResponse(AttendanceSite $site): JsonResponse
    {
        abort_unless($site->is_active, 404);

        $now = CarbonImmutable::now();

        return response()->json([
            'svg' => $this->qrCodes->svg($this->qrCodes->content($site, $now)),
            'generated_at' => $now->toIso8601String(),
            'refresh_seconds' => $site->qr_mode === QrMode::Static ? 3600 : $site->qr_rotation_seconds,
        ])->header('Cache-Control', 'no-store');
    }

    private function staticContent(AttendanceSite $site): string
    {
        $payload = [
            'site' => $site->uuid,
            'v' => $site->qr_version,
            'sig' => $this->qrCodes->sign($site, (string) $site->qr_version),
        ];

        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
    }
}
