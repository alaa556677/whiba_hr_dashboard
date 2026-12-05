<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CategoryRequest;
use App\Http\Resources\Api\NotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

class NotificationController extends Controller
{
    #[OA\Get(
        path: '/notifications',
        operationId: 'notifications',
        summary: 'Notifications grouped by today / this week / older, with the unread count',
        security: [['bearerAuth' => []]],
        tags: ['Notifications'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'category', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['requests', 'pay', 'attendance', 'leaves', 'general'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new EnvelopeResponse('Notification', paginated: true, properties: [
                new OA\Property(property: 'groups', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'key', type: 'string', enum: ['today', 'this_week', 'older']),
                    new OA\Property(property: 'label', type: 'string', example: 'اليوم'),
                    new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/Notification')),
                ], type: 'object')),
                new OA\Property(property: 'unread_count', type: 'integer', example: 2),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function index(CategoryRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        $paginator = EmployeeNotification::query()
            ->visibleTo($employee)
            ->when(NotificationCategory::tryFrom((string) $request->input('category')), fn ($query, $category) => $query->where('category', $category))
            ->latest()
            ->latest('id')
            ->paginate($request->integer('per_page', 30));

        $now = CarbonImmutable::now(Settings::timezone());
        $groups = $paginator->getCollection()
            ->groupBy(fn (EmployeeNotification $notification): string => match (true) {
                $notification->created_at->setTimezone(Settings::timezone())->isSameDay($now) => 'today',
                $notification->created_at->greaterThanOrEqualTo($now->subDays(7)) => 'this_week',
                default => 'older',
            });

        return ApiResponse::paginated($paginator, NotificationResource::class, [
            'groups' => collect(['today', 'this_week', 'older'])
                ->filter(fn (string $key): bool => $groups->has($key))
                ->map(fn (string $key): array => [
                    'key' => $key,
                    'label' => __("api.groups.{$key}"),
                    'items' => NotificationResource::collection($groups[$key])->resolve($request),
                ])
                ->values()
                ->all(),
            'unread_count' => EmployeeNotification::query()->unreadBy($employee)->count(),
        ]);
    }

    #[OA\Post(
        path: '/notifications/{id}/read',
        operationId: 'readNotification',
        summary: 'Mark one notification as read',
        security: [['bearerAuth' => []]],
        tags: ['Notifications'],
        parameters: [new LangHeader, new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new EnvelopeResponse(properties: [new OA\Property(property: 'unread_count', type: 'integer')]),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('Forbidden'),
            new ErrorResponse('NotFound'),
        ],
    )]
    public function read(Request $request, EmployeeNotification $notification): JsonResponse
    {
        Gate::authorize('view', $notification);

        /** @var Employee $employee */
        $employee = $request->user();
        $notification->markReadBy($employee);

        return ApiResponse::success(['unread_count' => EmployeeNotification::query()->unreadBy($employee)->count()], __('api.messages.notification_read'));
    }

    #[OA\Post(
        path: '/notifications/read-all',
        operationId: 'readAllNotifications',
        summary: 'Mark every notification as read',
        security: [['bearerAuth' => []]],
        tags: ['Notifications'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse(properties: [new OA\Property(property: 'unread_count', type: 'integer', example: 0)]), new ErrorResponse('Unauthenticated')],
    )]
    public function readAll(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        EmployeeNotification::query()->where('employee_id', $employee->id)->whereNull('read_at')->update(['read_at' => now()]);
        DB::table('employee_notification_reads')->insertOrIgnore(
            EmployeeNotification::query()->unreadBy($employee)->whereNull('employee_id')->pluck('id')
                ->map(fn (int $id): array => ['employee_notification_id' => $id, 'employee_id' => $employee->id, 'read_at' => now()])
                ->all(),
        );

        return ApiResponse::success(['unread_count' => 0], __('api.messages.all_read'));
    }
}
