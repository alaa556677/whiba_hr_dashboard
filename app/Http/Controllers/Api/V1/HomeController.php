<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PayrollStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\NotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Services\Leaves\LeaveService;
use App\Services\Payroll\PayrollService;
use App\Support\Format;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class HomeController extends Controller
{
    public function __construct(private PayrollService $payroll, private LeaveService $leaves) {}

    #[OA\Get(
        path: '/home',
        operationId: 'home',
        description: 'Everything the home screen shows. expected_pay is the current month payslip while in preparation, or a live estimate (is_estimate = true) when it is not generated yet.',
        summary: 'Home screen',
        security: [['bearerAuth' => []]],
        tags: ['Home'],
        parameters: [new LangHeader],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'greeting', type: 'string', example: 'صباح الخير'),
                new OA\Property(property: 'greeting_name', type: 'string', example: 'أحمد'),
                new OA\Property(property: 'job_title', type: 'string', example: 'محاسب أول'),
                new OA\Property(property: 'department', type: 'string', example: 'الإدارة المالية'),
                new OA\Property(property: 'today', properties: [
                    new OA\Property(property: 'date', type: 'string', format: 'date'),
                    new OA\Property(property: 'day_name', type: 'string'),
                    new OA\Property(property: 'shift', properties: [
                        new OA\Property(property: 'start', type: 'string', example: '09:00'),
                        new OA\Property(property: 'end', type: 'string', example: '17:00'),
                    ], type: 'object', nullable: true),
                    new OA\Property(property: 'check_in', type: 'string', example: '08:52', nullable: true),
                    new OA\Property(property: 'check_out', type: 'string', nullable: true),
                    new OA\Property(property: 'worked_minutes', type: 'integer'),
                    new OA\Property(property: 'status', type: 'string'),
                ], type: 'object'),
                new OA\Property(property: 'expected_pay', properties: [
                    new OA\Property(property: 'month', type: 'string', example: '2026-12'),
                    new OA\Property(property: 'month_name', type: 'string'),
                    new OA\Property(property: 'net', type: 'number', example: 14350),
                    new OA\Property(property: 'earnings_total', type: 'number'),
                    new OA\Property(property: 'deductions_total', type: 'number'),
                    new OA\Property(property: 'pay_date', type: 'string', format: 'date'),
                    new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
                    new OA\Property(property: 'is_estimate', type: 'boolean'),
                ], type: 'object'),
                new OA\Property(property: 'leave_balance', properties: [new OA\Property(property: 'available_days', type: 'number', example: 14)], type: 'object'),
                new OA\Property(property: 'debt', properties: [
                    new OA\Property(property: 'remaining_amount', type: 'number', example: 3500),
                    new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
                ], type: 'object'),
                new OA\Property(property: 'latest_updates', type: 'array', items: new OA\Items(ref: '#/components/schemas/Notification')),
                new OA\Property(property: 'unread_notifications', type: 'integer', example: 2),
            ]),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('Forbidden', 'account_suspended, password_change_required'),
        ],
    )]
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user()->loadMissing(['jobTitle', 'department', 'shift', 'activeLoan']);
        $timezone = Settings::timezone();
        $now = CarbonImmutable::now($timezone);

        $today = AttendanceRecord::query()
            ->with(['checkInSite', 'checkOutSite'])
            ->where('employee_id', $employee->id)
            ->whereDate('date', $now->toDateString())
            ->first();

        $annual = LeaveType::query()->where('code', LeaveType::Annual)->first();

        return ApiResponse::success([
            'greeting' => __($now->hour < 12 ? 'api.greeting.morning' : 'api.greeting.evening'),
            'greeting_name' => $employee->first_name,
            'job_title' => $employee->jobTitle?->name,
            'department' => $employee->department?->name,
            'today' => [
                'date' => $now->toDateString(),
                'day_name' => Format::dayName($now),
                'shift' => $employee->shift ? ['start' => $employee->shift->startsAt(), 'end' => $employee->shift->endsAt()] : null,
                'check_in' => Format::time($today?->check_in_at, $today?->checkInSite?->timezone),
                'check_out' => Format::time($today?->check_out_at, $today?->checkOutSite?->timezone),
                'worked_minutes' => $today?->worked_minutes ?? 0,
                'status' => $today?->status->value ?? 'no_record',
            ],
            'expected_pay' => $this->expectedPay($employee, $now),
            'leave_balance' => [
                'available_days' => $annual ? $this->leaves->balance($employee, $annual, $now->year)->available_days : 0,
            ],
            'debt' => [
                'remaining_amount' => Format::money($employee->activeLoan?->remaining_amount),
                'currency' => Settings::currency(),
            ],
            'latest_updates' => NotificationResource::collection(
                EmployeeNotification::query()->visibleTo($employee)->latest()->limit(3)->get()
            )->resolve($request),
            'unread_notifications' => EmployeeNotification::query()->unreadBy($employee)->count(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function expectedPay(Employee $employee, CarbonImmutable $now): array
    {
        $payslip = Payslip::query()
            ->with('period')
            ->where('employee_id', $employee->id)
            ->whereHas('period', fn ($query) => $query->where('year', $now->year)->where('month', $now->month)
                ->whereIn('status', [PayrollStatus::InPreparation, PayrollStatus::Approved]))
            ->first();

        $period = $this->payroll->periodFor($now->year, $now->month);
        $values = $payslip
            ? ['earnings_total' => $payslip->earnings_total, 'deductions_total' => $payslip->deductions_total, 'net' => $payslip->net]
            : $this->payroll->estimate($employee, $now);

        return [
            'month' => $now->format('Y-m'),
            'month_name' => Format::monthName($now),
            'net' => Format::money($values['net']),
            'earnings_total' => Format::money($values['earnings_total']),
            'deductions_total' => Format::money($values['deductions_total']),
            'pay_date' => Format::date($period->pay_date),
            'currency' => Settings::currency(),
            'is_estimate' => $payslip === null,
        ];
    }
}
