<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MonthRequest;
use App\Http\Requests\Api\ScanRequest;
use App\Http\Resources\Api\AttendanceDayResource;
use App\Http\Resources\Api\AttendanceSiteResource;
use App\Http\Responses\ApiResponse;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendanceScanService;
use App\Support\Format;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class AttendanceController extends Controller
{
    #[OA\Get(
        path: '/attendance/sites',
        operationId: 'attendanceSites',
        description: 'Replaces the site list hard-coded in the app.',
        summary: 'Active sites the employee may scan at',
        security: [['bearerAuth' => []]],
        tags: ['Attendance'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse('AttendanceSite', list: true), new ErrorResponse('Unauthenticated')],
    )]
    public function sites(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        return ApiResponse::success(AttendanceSiteResource::collection($employee->allowedSitesQuery()->get())->resolve($request));
    }

    #[OA\Get(
        path: '/attendance/config',
        operationId: 'attendanceConfig',
        summary: 'Shift and scan limits used by the app',
        security: [['bearerAuth' => []]],
        tags: ['Attendance'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'shift', ref: '#/components/schemas/Shift', nullable: true),
                new OA\Property(property: 'work_days', type: 'array', items: new OA\Items(type: 'integer'), example: [0, 1, 2, 3, 4]),
                new OA\Property(property: 'max_code_age_seconds', type: 'integer', example: 300),
                new OA\Property(property: 'max_location_error_meters', type: 'integer', example: 100),
                new OA\Property(property: 'timezone', type: 'string', example: 'Africa/Cairo'),
                new OA\Property(property: 'server_time', type: 'string', format: 'date-time'),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function config(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user()->loadMissing('shift');
        $shift = $employee->shift;

        return ApiResponse::success([
            'shift' => $shift ? ['name' => $shift->name, 'start_time' => $shift->startsAt(), 'end_time' => $shift->endsAt(), 'grace_minutes' => $shift->grace_minutes, 'work_days' => $shift->workDays()] : null,
            'work_days' => $shift?->workDays() ?? Settings::workDays(),
            'max_code_age_seconds' => Settings::int('qr_max_age_seconds'),
            'max_location_error_meters' => Settings::int('max_location_error_meters'),
            'timezone' => Settings::timezone(),
            'server_time' => now()->setTimezone(Settings::timezone())->toIso8601String(),
        ]);
    }

    #[OA\Post(
        path: '/attendance/scan',
        operationId: 'attendanceScan',
        description: "Send the scanned QR content with a fresh GPS position. The server checks the signature and the site (codes do not expire), the position (not mocked, accuracy, radius) and the allowed site, then records the time with the server clock. First scan of the day = check-in, next = check-out (later scans update the check-out; scans within 1 minute are ignored).\n\nRefusals (the message says which case): invalid_code (forged or unknown code, another company's code, already checked out manually) and fake_location (mocked position, weak accuracy, or outside the radius with data.distance_meters).",
        summary: 'Check in / check out by QR code',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['code', 'latitude', 'longitude', 'accuracy', 'is_mocked'], properties: [
            new OA\Property(property: 'code', description: 'The raw QR content', type: 'string', example: '{"site":"9b1d…","time":"2026-12-05T06:52:10Z","sig":"…"}'),
            new OA\Property(property: 'latitude', type: 'number', example: 30.04441),
            new OA\Property(property: 'longitude', type: 'number', example: 31.23571),
            new OA\Property(property: 'accuracy', description: 'meters', type: 'number', example: 8.5),
            new OA\Property(property: 'is_mocked', type: 'boolean', example: false),
            new OA\Property(property: 'client_time', description: 'Phone network time (audit only)', type: 'string', example: '2026-12-05T08:52:09+02:00'),
        ])),
        tags: ['Attendance'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse('ScanResult'),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('Forbidden', 'account_suspended'),
            new ErrorResponse('ValidationError', 'validation_error, invalid_code, fake_location'),
            new ErrorResponse('TooManyRequests'),
        ],
    )]
    public function scan(ScanRequest $request, AttendanceScanService $scanner): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user()->loadMissing('shift');

        $result = $scanner->scan($employee, [
            'code' => (string) $request->input('code'),
            'latitude' => $request->float('latitude'),
            'longitude' => $request->float('longitude'),
            'accuracy' => $request->float('accuracy'),
            'is_mocked' => $request->boolean('is_mocked'),
            'client_time' => $request->input('client_time'),
        ], [
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'ip' => $request->ip(),
            'device' => $request->header('X-Device'),
        ]);

        $site = $result->site;
        $record = $result->record->load(['checkInSite', 'checkOutSite', 'leaveType']);
        $shift = $employee->shift;
        $earlyMinutes = 0;

        if ($shift && $result->type === 'check_in') {
            [$start] = app(AttendanceCalculator::class)->shiftBounds($shift, CarbonImmutable::parse($record->date->format('Y-m-d'), $site->timezone));
            $earlyMinutes = max(0, (int) floor($result->recordedAt->diffInMinutes($start)));
        }

        $time = Format::time($result->recordedAt, $site->timezone);

        return ApiResponse::success([
            'type' => $result->type,
            'recorded_at' => Format::dateTime($result->recordedAt, $site->timezone),
            'site' => ['id' => $site->uuid, 'name' => $site->name],
            'shift' => $shift ? ['start' => $shift->startsAt(), 'end' => $shift->endsAt()] : null,
            'early_minutes' => $earlyMinutes,
            'late_minutes' => $record->late_minutes,
            'early_leave_minutes' => $record->early_leave_minutes,
            'overtime_minutes' => $record->overtime_minutes,
            'method' => 'barcode',
            'ignored' => $result->ignored,
            'record' => (new AttendanceDayResource($record))->resolve($request),
        ], $result->ignored
            ? __('api.messages.scan_ignored')
            : __($result->type === 'check_in' ? 'api.messages.check_in_recorded' : 'api.messages.check_out_recorded', ['time' => $time]));
    }

    #[OA\Get(
        path: '/attendance/today',
        operationId: 'attendanceToday',
        summary: "Today's record and the last record (\"check-out yesterday 17:05 · Main entrance gate\")",
        security: [['bearerAuth' => []]],
        tags: ['Attendance'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'date', type: 'string', format: 'date'),
                new OA\Property(property: 'today', ref: '#/components/schemas/AttendanceDay', nullable: true),
                new OA\Property(property: 'last_record', properties: [
                    new OA\Property(property: 'type', type: 'string', enum: ['check_in', 'check_out']),
                    new OA\Property(property: 'date', type: 'string', format: 'date'),
                    new OA\Property(property: 'time', type: 'string', example: '17:05'),
                    new OA\Property(property: 'site', type: 'string', example: 'البوابة الرئيسية'),
                    new OA\Property(property: 'text', type: 'string', example: 'انصراف أمس 17:05 · البوابة الرئيسية'),
                ], type: 'object', nullable: true),
                new OA\Property(property: 'next_action', type: 'string', enum: ['check_in', 'check_out']),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function today(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $now = CarbonImmutable::now(Settings::timezone());

        $today = AttendanceRecord::query()->with(['checkInSite', 'checkOutSite', 'leaveType'])
            ->where('employee_id', $employee->id)->whereDate('date', $now->toDateString())->first();

        $last = AttendanceRecord::query()->with(['checkInSite', 'checkOutSite'])
            ->where('employee_id', $employee->id)->whereNotNull('check_in_at')
            ->orderByDesc('date')->first();

        return ApiResponse::success([
            'date' => $now->toDateString(),
            'today' => $today ? (new AttendanceDayResource($today))->resolve($request) : null,
            'last_record' => $last ? $this->lastRecord($last, $now) : null,
            'next_action' => $today?->check_in_at ? 'check_out' : 'check_in',
        ]);
    }

    #[OA\Get(
        path: '/attendance/month',
        operationId: 'attendanceMonth',
        summary: 'Monthly stats and the day log',
        security: [['bearerAuth' => []]],
        tags: ['Attendance'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'month', description: 'YYYY-MM (default: current month)', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: '2026-09')),
        ],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'month', type: 'string', example: '2026-09'),
                new OA\Property(property: 'month_name', type: 'string'),
                new OA\Property(property: 'stats', properties: [
                    new OA\Property(property: 'attendance_days', type: 'integer', example: 19),
                    new OA\Property(property: 'late_days', type: 'integer', example: 2),
                    new OA\Property(property: 'late_minutes', type: 'integer', example: 25),
                    new OA\Property(property: 'leave_days', type: 'integer', example: 1),
                    new OA\Property(property: 'absent_days', type: 'integer', example: 0),
                    new OA\Property(property: 'overtime_hours', type: 'number', example: 4.5),
                ], type: 'object'),
                new OA\Property(property: 'days', type: 'array', items: new OA\Items(ref: '#/components/schemas/AttendanceDay')),
            ]),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('ValidationError'),
        ],
    )]
    public function month(MonthRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $month = $request->filled('month')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfDay()
            : CarbonImmutable::now(Settings::timezone())->startOfMonth();

        $records = AttendanceRecord::query()
            ->with(['checkInSite', 'checkOutSite', 'leaveType'])
            ->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $month->toDateString())
            ->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->orderBy('date')
            ->get();

        return ApiResponse::success([
            'month' => $month->format('Y-m'),
            'month_name' => Format::monthName($month),
            'stats' => [
                'attendance_days' => $records->whereNotNull('check_in_at')->count(),
                'late_days' => $records->where('late_minutes', '>', 0)->count(),
                'late_minutes' => (int) $records->sum('late_minutes'),
                'leave_days' => $records->where('status', AttendanceStatus::OnLeave)->count(),
                'absent_days' => $records->where('status', AttendanceStatus::Absent)->count(),
                'overtime_hours' => round($records->sum('overtime_minutes') / 60, 1),
            ],
            'days' => AttendanceDayResource::collection($records)->resolve($request),
        ]);
    }

    /**
     * @return array<string, string|null>
     */
    private function lastRecord(AttendanceRecord $record, CarbonImmutable $now): array
    {
        $isCheckOut = $record->check_out_at !== null;
        $site = $isCheckOut ? ($record->checkOutSite ?? $record->checkInSite) : $record->checkInSite;
        $time = Format::time($isCheckOut ? $record->check_out_at : $record->check_in_at, $site?->timezone);
        $date = $record->date;

        $day = match (true) {
            $date->isSameDay($now) => '',
            $date->isSameDay($now->subDay()) => __('api.yesterday'),
            default => Format::dayName($date),
        };

        return [
            'type' => $isCheckOut ? 'check_out' : 'check_in',
            'date' => Format::date($date),
            'time' => $time,
            'site' => $site?->name,
            'text' => preg_replace('/\s+/', ' ', __('api.last_record', [
                'type' => __($isCheckOut ? 'api.check_out' : 'api.check_in'),
                'day' => $day,
                'time' => $time,
                'site' => $site?->name ?? '',
            ])),
        ];
    }
}
