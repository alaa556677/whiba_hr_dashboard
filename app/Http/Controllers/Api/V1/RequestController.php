<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RequestCategory;
use App\Enums\RequestStepName;
use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FormDataRequest;
use App\Http\Requests\Api\ListRequestsRequest;
use App\Http\Requests\Api\Requests\StoreEmployeeRequest;
use App\Http\Resources\Api\LoanResource;
use App\Http\Resources\Api\PayslipItemResource;
use App\Http\Resources\Api\RequestDetailResource;
use App\Http\Resources\Api\RequestResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Models\PayslipItem;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Services\Leaves\LeaveService;
use App\Services\Payroll\PayrollService;
use App\Services\Requests\RequestService;
use App\Support\Format;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RequestController extends Controller
{
    public function __construct(private RequestService $requests, private LeaveService $leaves, private PayrollService $payroll) {}

    #[OA\Get(
        path: '/requests',
        operationId: 'listRequests',
        description: '"My requests" and "Track my requests", newest first, with the current step ("With HR", "Awaiting direct manager").',
        summary: 'List my requests',
        security: [['bearerAuth' => []]],
        tags: ['Requests'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'category', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['attendance_leaves', 'financial', 'complaints', 'documents'])),
            new OA\Parameter(name: 'type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['leave', 'permission', 'mission', 'correction', 'certificate', 'advance', 'early_payment', 'complaint', 'deduction_appeal'])),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'approved', 'rejected', 'completed', 'cancelled'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [new EnvelopeResponse('Request', paginated: true), new ErrorResponse('Unauthenticated'), new ErrorResponse('ValidationError')],
    )]
    public function index(ListRequestsRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        $paginator = $employee->requests()
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->input('category')))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($paginator, RequestResource::class);
    }

    #[OA\Get(
        path: '/requests/{id}',
        operationId: 'showRequest',
        summary: 'Request details, steps, decision note and files',
        security: [['bearerAuth' => []]],
        tags: ['Requests'],
        parameters: [new LangHeader, new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new EnvelopeResponse('RequestDetail'), new ErrorResponse('Unauthenticated'), new ErrorResponse('Forbidden'), new ErrorResponse('NotFound')],
    )]
    public function show(EmployeeRequest $employeeRequest): JsonResponse
    {
        Gate::authorize('view', $employeeRequest);

        return ApiResponse::success(new RequestDetailResource($employeeRequest->load('steps')));
    }

    #[OA\Post(
        path: '/requests',
        operationId: 'storeRequest',
        description: "Send \"type\" and the payload fields of that type (see the *Payload schemas). Use multipart/form-data when attaching a file (\"attachment\" or \"attachments[]\").\n\nBusiness refusals: insufficient_balance, notice_too_short, no_working_days, overlapping_request, attachment_required (leave); permission_limit_reached, permission_too_long (permission); deadline_passed (correction); loan_not_found, amount_exceeds_remaining (early_payment); not_appealable, duplicate_appeal (deduction_appeal).",
        summary: 'Send a request (any type)',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: [
            new OA\JsonContent(oneOf: [
                new OA\Schema(ref: '#/components/schemas/LeavePayload'),
                new OA\Schema(ref: '#/components/schemas/PermissionPayload'),
                new OA\Schema(ref: '#/components/schemas/MissionPayload'),
                new OA\Schema(ref: '#/components/schemas/CorrectionPayload'),
                new OA\Schema(ref: '#/components/schemas/CertificatePayload'),
                new OA\Schema(ref: '#/components/schemas/AdvancePayload'),
                new OA\Schema(ref: '#/components/schemas/EarlyPaymentPayload'),
                new OA\Schema(ref: '#/components/schemas/ComplaintPayload'),
                new OA\Schema(ref: '#/components/schemas/DeductionAppealPayload'),
            ], example: ['type' => 'leave', 'leave_type' => 'annual', 'from_date' => '2026-12-20', 'to_date' => '2026-12-22', 'half_day' => false, 'notes' => 'سفر عائلي']),
            new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(oneOf: [
                new OA\Schema(ref: '#/components/schemas/LeavePayload'),
                new OA\Schema(ref: '#/components/schemas/ComplaintPayload'),
                new OA\Schema(ref: '#/components/schemas/DeductionAppealPayload'),
            ])),
        ]),
        tags: ['Requests'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse('RequestDetail', description: 'Created', status: 201),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('NotFound', 'not_found, loan_not_found'),
            new ErrorResponse('ValidationError', 'validation_error, insufficient_balance, notice_too_short, no_working_days, overlapping_request, attachment_required, permission_limit_reached, permission_too_long, deadline_passed, amount_exceeds_remaining, not_appealable, duplicate_appeal'),
        ],
    )]
    public function store(Request $request): JsonResponse
    {
        $request->validate(['type' => ['required', Rule::enum(RequestType::class)]]);
        $type = RequestType::from($request->input('type'));

        /** @var StoreEmployeeRequest $form */
        $form = app(StoreEmployeeRequest::forType($type));

        /** @var Employee $employee */
        $employee = $request->user()->loadMissing('manager');
        $created = $this->requests->submit($employee, $type, $form->payload(), $form->uploadedFiles());

        $message = $created->current_step === RequestStepName::Manager && $employee->manager
            ? __('api.messages.request_sent_to_manager', ['name' => $employee->manager->full_name])
            : __('api.messages.request_sent');

        return ApiResponse::success(new RequestDetailResource($created), $message, 201);
    }

    #[OA\Post(
        path: '/requests/{id}/cancel',
        operationId: 'cancelRequest',
        summary: 'Cancel a request (only while pending)',
        security: [['bearerAuth' => []]],
        tags: ['Requests'],
        parameters: [new LangHeader, new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new EnvelopeResponse('RequestDetail'),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('Forbidden'),
            new ErrorResponse('NotFound'),
            new ErrorResponse('ValidationError', 'request_not_pending'),
        ],
    )]
    public function cancel(EmployeeRequest $employeeRequest): JsonResponse
    {
        Gate::authorize('cancel', $employeeRequest);

        return ApiResponse::success(
            new RequestDetailResource($this->requests->cancel($employeeRequest)->load('steps')),
            __('api.messages.request_cancelled'),
        );
    }

    #[OA\Get(
        path: '/requests/form-data',
        operationId: 'requestFormData',
        description: 'Leave types with available days, remaining permissions this month ("1 of 2"), correction deadline, advance max and installment choices, the current open advance, colleagues for "substitute colleague", the direct manager ("sent to Mr. … for approval") and the appealable deductions. Pass ?type= to get only what one form needs.',
        summary: 'What the request forms need',
        security: [['bearerAuth' => []]],
        tags: ['Requests'],
        parameters: [new LangHeader, new OA\Parameter(name: 'type', in: 'query', required: false, schema: new OA\Schema(type: 'string'))],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'categories', description: 'The four request groups and the types under each', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'code', type: 'string', example: 'attendance_leaves'),
                    new OA\Property(property: 'name', type: 'string', example: 'حضور وإجازات'),
                    new OA\Property(property: 'types', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'code', type: 'string', example: 'leave'),
                        new OA\Property(property: 'name', type: 'string', example: 'إجازة'),
                    ], type: 'object')),
                ], type: 'object')),
                new OA\Property(property: 'leave_types', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'code', type: 'string', example: 'annual'),
                    new OA\Property(property: 'name', type: 'string', example: 'سنوية'),
                    new OA\Property(property: 'available_days', type: 'number', example: 14),
                    new OA\Property(property: 'is_paid', type: 'boolean'),
                    new OA\Property(property: 'requires_attachment', type: 'boolean'),
                    new OA\Property(property: 'min_notice_days', type: 'integer'),
                    new OA\Property(property: 'allows_half_day', type: 'boolean'),
                ], type: 'object')),
                new OA\Property(property: 'permissions', properties: [
                    new OA\Property(property: 'used', type: 'integer', example: 1),
                    new OA\Property(property: 'allowed', type: 'integer', example: 2),
                    new OA\Property(property: 'remaining', type: 'integer', example: 1),
                    new OA\Property(property: 'max_hours', type: 'number', example: 2),
                ], type: 'object'),
                new OA\Property(property: 'correction_deadline', type: 'string', format: 'date'),
                new OA\Property(property: 'advance', properties: [
                    new OA\Property(property: 'max_amount', type: 'number', example: 10000),
                    new OA\Property(property: 'installment_choices', type: 'array', items: new OA\Items(type: 'integer'), example: [3, 6, 10, 12]),
                    new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
                    new OA\Property(property: 'net_salary', description: 'Net of the latest payslip (or a live estimate), so the app can show "installment = X% of your net salary"', type: 'number', example: 14350),
                    new OA\Property(property: 'open_loan', ref: '#/components/schemas/Loan', nullable: true),
                ], type: 'object'),
                new OA\Property(property: 'colleagues', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'job_title', type: 'string'),
                ], type: 'object')),
                new OA\Property(property: 'direct_manager', properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'name', type: 'string', example: 'خالد سمير'),
                ], type: 'object', nullable: true),
                new OA\Property(property: 'appealable_deductions', type: 'array', items: new OA\Items(ref: '#/components/schemas/PayslipItem')),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function formData(FormDataRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user()->loadMissing(['manager', 'activeLoan.installments']);
        $type = $request->filled('type') ? RequestType::from($request->input('type')) : null;
        $wants = fn (RequestType ...$types): bool => $type === null || in_array($type, $types, true);
        $now = CarbonImmutable::now(Settings::timezone());
        $data = [
            'categories' => array_map(fn (RequestCategory $category): array => [
                'code' => $category->value,
                'name' => $category->label(),
                'types' => array_map(fn (RequestType $requestType): array => ['code' => $requestType->value, 'name' => $requestType->label()], $category->types()),
            ], RequestCategory::cases()),
        ];

        if ($wants(RequestType::Leave)) {
            $data['leave_types'] = LeaveType::query()->active()->orderBy('id')->get()->map(fn (LeaveType $leaveType): array => [
                'code' => $leaveType->code,
                'name' => $leaveType->name,
                'available_days' => $leaveType->has_balance ? $this->leaves->balance($employee, $leaveType, $now->year)->available_days : null,
                'is_paid' => $leaveType->is_paid,
                'requires_attachment' => $leaveType->requires_attachment,
                'min_notice_days' => $leaveType->code === LeaveType::Annual ? max($leaveType->min_notice_days, Settings::int('annual_leave_notice_days')) : $leaveType->min_notice_days,
                'allows_half_day' => $leaveType->allows_half_day,
            ])->all();

            $data['colleagues'] = Employee::query()->active()
                ->where('department_id', $employee->department_id)->whereKeyNot($employee->id)
                ->with('jobTitle')->orderBy('first_name')->limit(100)->get()
                ->map(fn (Employee $colleague): array => ['id' => $colleague->id, 'name' => $colleague->full_name, 'job_title' => $colleague->jobTitle?->name])
                ->all();
        }

        if ($wants(RequestType::Permission)) {
            $used = $this->leaves->permissionsUsedInMonth($employee, $now);
            $allowed = Settings::int('permissions_per_month');
            $data['permissions'] = ['used' => $used, 'allowed' => $allowed, 'remaining' => max(0, $allowed - $used), 'max_hours' => Settings::float('permission_max_hours')];
        }

        if ($wants(RequestType::Correction)) {
            $data['correction_deadline'] = $now->endOfMonth()->addDays(Settings::int('correction_deadline_days'))->toDateString();
        }

        if ($wants(RequestType::Advance, RequestType::EarlyPayment)) {
            $data['advance'] = [
                'max_amount' => Settings::float('advance_max_amount'),
                'installment_choices' => array_map('intval', (array) Settings::get('advance_installment_choices')),
                'currency' => Settings::currency(),
                'net_salary' => Format::money($employee->payslips()->latest('id')->value('net') ?? $this->payroll->estimate($employee, $now)['net']),
                'open_loan' => $employee->activeLoan ? (new LoanResource($employee->activeLoan))->resolve($request) : null,
            ];
        }

        if ($wants(RequestType::DeductionAppeal)) {
            $data['appealable_deductions'] = PayslipItemResource::collection(
                PayslipItem::query()
                    ->whereHas('payslip', fn ($query) => $query->where('employee_id', $employee->id))
                    ->where('is_appealable', true)
                    ->where('status', 'active')
                    ->where('created_at', '>=', $now->subMonths(3))
                    ->latest()
                    ->get()
                    ->filter(fn (PayslipItem $item): bool => $item->canBeAppealed())
                    ->values()
            )->resolve($request);
        }

        $data['direct_manager'] = $employee->manager ? ['id' => $employee->manager->id, 'name' => $employee->manager->full_name] : null;

        return ApiResponse::success($data);
    }

    #[OA\Get(
        path: '/requests/{id}/files/{index}',
        operationId: 'requestFile',
        summary: 'Download a file attached to a request',
        security: [['bearerAuth' => []]],
        tags: ['Requests'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'index', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'The file', content: new OA\MediaType(mediaType: 'application/octet-stream')),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('Forbidden'),
            new ErrorResponse('NotFound'),
        ],
    )]
    public function file(EmployeeRequest $employeeRequest, int $index): StreamedResponse
    {
        Gate::authorize('view', $employeeRequest);
        $file = ($employeeRequest->attachments ?? [])[$index] ?? abort(404);

        return Storage::disk('local')->download($file['path'], $file['name'] ?? null);
    }

    #[OA\Get(
        path: '/requests/{id}/result',
        operationId: 'requestResult',
        summary: 'Download the result file (e.g. the certificate PDF)',
        security: [['bearerAuth' => []]],
        tags: ['Requests'],
        parameters: [new LangHeader, new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'The file', content: new OA\MediaType(mediaType: 'application/pdf')),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('Forbidden'),
            new ErrorResponse('NotFound'),
        ],
    )]
    public function result(EmployeeRequest $employeeRequest): StreamedResponse
    {
        Gate::authorize('view', $employeeRequest);
        abort_if($employeeRequest->result_file === null || ! Storage::disk('local')->exists($employeeRequest->result_file), 404);

        return Storage::disk('local')->download($employeeRequest->result_file);
    }
}
