<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListRequestsRequest;
use App\Http\Resources\Api\HolidayResource;
use App\Http\Resources\Api\RequestResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PublicHoliday;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Services\Leaves\LeaveService;
use App\Support\Format;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class LeaveController extends Controller
{
    public function __construct(private LeaveService $leaves) {}

    #[OA\Get(
        path: '/leaves/summary',
        operationId: 'leavesSummary',
        description: '"Used 4 days · Booked 3 days (approved) · 14 days available of 21 · balance expires on …"',
        summary: 'Leave balances and this month\'s permissions',
        security: [['bearerAuth' => []]],
        tags: ['Leaves'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'year', type: 'integer', example: 2026),
                new OA\Property(property: 'balances', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'code', type: 'string', example: 'annual'),
                    new OA\Property(property: 'name', type: 'string', example: 'سنوية'),
                    new OA\Property(property: 'total', type: 'number', example: 21),
                    new OA\Property(property: 'carried_over', type: 'number', example: 0),
                    new OA\Property(property: 'used', type: 'number', example: 4),
                    new OA\Property(property: 'booked', type: 'number', example: 3),
                    new OA\Property(property: 'available', type: 'number', example: 14),
                    new OA\Property(property: 'expires_at', type: 'string', format: 'date'),
                ], type: 'object')),
                new OA\Property(property: 'annual', description: 'Shortcut to the annual balance', type: 'object'),
                new OA\Property(property: 'permissions', properties: [
                    new OA\Property(property: 'used', type: 'integer', example: 1),
                    new OA\Property(property: 'allowed', type: 'integer', example: 2),
                ], type: 'object'),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function summary(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $now = CarbonImmutable::now(Settings::timezone());

        $balances = LeaveType::query()->active()->where('has_balance', true)->orderBy('id')->get()
            ->map(function (LeaveType $leaveType) use ($employee, $now): array {
                $balance = $this->leaves->balance($employee, $leaveType, $now->year);

                return [
                    'code' => $leaveType->code,
                    'name' => $leaveType->name,
                    'total' => $balance->entitled_days,
                    'carried_over' => $balance->carried_over_days,
                    'used' => $balance->used_days,
                    'booked' => $balance->booked_days,
                    'available' => $balance->available_days,
                    'expires_at' => Format::date($balance->expires_at),
                ];
            });

        return ApiResponse::success([
            'year' => $now->year,
            'balances' => $balances->values()->all(),
            'annual' => $balances->firstWhere('code', LeaveType::Annual),
            'permissions' => [
                'used' => $this->leaves->permissionsUsedInMonth($employee, $now),
                'allowed' => Settings::int('permissions_per_month'),
            ],
        ]);
    }

    #[OA\Get(
        path: '/leaves/requests',
        operationId: 'leaveRequests',
        summary: 'My leave and permission requests',
        security: [['bearerAuth' => []]],
        tags: ['Leaves'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new EnvelopeResponse('Request', paginated: true), new ErrorResponse('Unauthenticated')],
    )]
    public function requests(ListRequestsRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        $paginator = $employee->requests()
            ->whereIn('type', [RequestType::Leave, RequestType::Permission])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($paginator, RequestResource::class);
    }

    #[OA\Get(
        path: '/holidays/upcoming',
        operationId: 'upcomingHolidays',
        summary: 'Upcoming public holidays',
        security: [['bearerAuth' => []]],
        tags: ['Leaves'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse('Holiday', list: true), new ErrorResponse('Unauthenticated')],
    )]
    public function holidays(Request $request): JsonResponse
    {
        $holidays = PublicHoliday::query()
            ->whereDate('date', '>=', CarbonImmutable::now(Settings::timezone())->toDateString())
            ->orderBy('date')
            ->limit(20)
            ->get();

        return ApiResponse::success(HolidayResource::collection($holidays)->resolve($request));
    }
}
