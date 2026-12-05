<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IncentiveType;
use App\Enums\PayslipItemCategory;
use App\Enums\PayslipItemKind;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MonthRequest;
use App\Http\Requests\Api\YearRequest;
use App\Http\Resources\Api\PayslipDetailResource;
use App\Http\Resources\Api\PayslipItemResource;
use App\Http\Resources\Api\PayslipResource;
use App\Http\Responses\ApiResponse;
use App\Models\AttendanceRecord;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\Incentive;
use App\Models\Payslip;
use App\Models\PayslipItem;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Services\Payroll\PayrollService;
use App\Services\Pdf\PayslipPdf;
use App\Support\Format;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;

class SalaryController extends Controller
{
    public function __construct(private PayrollService $payroll) {}

    #[OA\Get(
        path: '/payslips',
        operationId: 'payslips',
        summary: 'Months of a year with net and status (Paid / In preparation)',
        security: [['bearerAuth' => []]],
        tags: ['Salary'],
        parameters: [new LangHeader, new OA\Parameter(name: 'year', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 2026))],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'year', type: 'integer', example: 2026),
                new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/Payslip')),
            ]),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('ValidationError'),
        ],
    )]
    public function index(YearRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $year = $request->integer('year', (int) now()->year);

        $payslips = $employee->payslips()
            ->with('period')
            ->whereHas('period', fn ($query) => $query->where('year', $year)->where('status', '!=', 'draft'))
            ->get()
            ->sortByDesc(fn (Payslip $payslip): int => $payslip->period->month)
            ->values();

        return ApiResponse::success([
            'year' => $year,
            'currency' => Settings::currency(),
            'items' => PayslipResource::collection($payslips)->resolve($request),
        ]);
    }

    #[OA\Get(
        path: '/payslips/{year}/{month}',
        operationId: 'payslip',
        summary: 'Payslip of a month: net, status, pay date, payment method, totals and breakdown',
        security: [['bearerAuth' => []]],
        tags: ['Salary'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 2026)),
            new OA\Parameter(name: 'month', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 9)),
        ],
        responses: [new EnvelopeResponse('PayslipDetail'), new ErrorResponse('Unauthenticated'), new ErrorResponse('NotFound', 'no_payslip')],
    )]
    public function show(Request $request, int $year, int $month): JsonResponse
    {
        return ApiResponse::success(new PayslipDetailResource($this->findPayslip($request->user(), $year, $month)->load('activeItems')));
    }

    #[OA\Get(
        path: '/payslips/{year}/{month}/pdf',
        operationId: 'payslipPdf',
        summary: 'Payslip PDF (Arabic or English, from Accept-Language)',
        security: [['bearerAuth' => []]],
        tags: ['Salary'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'month', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'PDF file', content: new OA\MediaType(mediaType: 'application/pdf')),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('NotFound', 'no_payslip'),
        ],
    )]
    public function pdf(Request $request, int $year, int $month, PayslipPdf $pdf): Response
    {
        $payslip = $this->findPayslip($request->user(), $year, $month);
        $locale = app()->getLocale();
        $name = sprintf('payslip-%d-%02d-%s.pdf', $year, $month, $locale);
        $stored = $pdf->storedPath($payslip, $locale);

        if ($stored !== null) {
            return Storage::disk('local')->download($stored, $name, ['Content-Type' => 'application/pdf']);
        }

        return response($pdf->render($payslip, $locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
        ]);
    }

    #[OA\Get(
        path: '/benefits',
        operationId: 'benefits',
        description: 'Salary & allowances (basic, transport, meal…), incentives/bonuses with "approved by … · date", overtime hours × rate.',
        summary: 'Benefits (earnings) of a month',
        security: [['bearerAuth' => []]],
        tags: ['Salary'],
        parameters: [
            new LangHeader,
            new OA\Parameter(name: 'month', description: 'YYYY-MM', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: '2026-09')),
            new OA\Parameter(name: 'filter', in: 'query', required: false, schema: new OA\Schema(type: 'string', default: 'all', enum: ['all', 'salary', 'incentives', 'bonuses'])),
        ],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'month', type: 'string', example: '2026-09'),
                new OA\Property(property: 'total', type: 'number', example: 15550),
                new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
                new OA\Property(property: 'year_to_date_incentives', type: 'number', example: 4500),
                new OA\Property(property: 'sections', properties: [
                    new OA\Property(property: 'salary', type: 'array', items: new OA\Items(ref: '#/components/schemas/PayslipItem')),
                    new OA\Property(property: 'incentives', type: 'array', items: new OA\Items(properties: [
                        new OA\Property(property: 'title', type: 'string'),
                        new OA\Property(property: 'type', type: 'string', enum: ['incentive', 'bonus', 'refund']),
                        new OA\Property(property: 'amount', type: 'number'),
                        new OA\Property(property: 'approved_by', type: 'string'),
                        new OA\Property(property: 'approved_at', type: 'string', format: 'date'),
                        new OA\Property(property: 'approval_text', type: 'string', example: 'اعتمدها خالد سمير · 2026-09-20'),
                    ], type: 'object')),
                    new OA\Property(property: 'overtime', properties: [
                        new OA\Property(property: 'hours', type: 'number', example: 4),
                        new OA\Property(property: 'rate', type: 'number', example: 112.5),
                        new OA\Property(property: 'amount', type: 'number', example: 450),
                    ], type: 'object'),
                ], type: 'object'),
            ]),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('ValidationError'),
        ],
    )]
    public function benefits(MonthRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user()->loadMissing('shift');
        $month = $this->month($request);
        $filter = $request->input('filter', 'all');
        $payslip = $this->payslipFor($employee, $month);

        $salaryItems = $payslip
            ? $payslip->activeItems->whereIn('category', [PayslipItemCategory::Salary, PayslipItemCategory::Allowance])->values()
            : collect($this->payroll->buildItems($employee, $month))
                ->filter(fn (array $item): bool => in_array($item['category'], [PayslipItemCategory::Salary, PayslipItemCategory::Allowance], true))
                ->map(fn (array $item): PayslipItem => new PayslipItem($item))
                ->values();

        $incentives = Incentive::query()->with('approver')->approved()
            ->where('employee_id', $employee->id)
            ->whereDate('month', $month->toDateString())
            ->when($filter === 'incentives', fn ($query) => $query->where('type', IncentiveType::Incentive))
            ->when($filter === 'bonuses', fn ($query) => $query->whereIn('type', [IncentiveType::Bonus, IncentiveType::Refund]))
            ->get();

        $overtimeMinutes = (int) AttendanceRecord::query()->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $month->toDateString())->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->sum('overtime_minutes');
        $rate = $this->payroll->overtimeHourRate($employee);
        $hours = round($overtimeMinutes / 60, 2);

        $yearToDate = (float) Incentive::query()->approved()->where('employee_id', $employee->id)
            ->whereDate('month', '>=', $month->startOfYear()->toDateString())
            ->whereDate('month', '<=', $month->toDateString())
            ->sum('amount');

        $sections = [
            'salary' => in_array($filter, ['all', 'salary'], true) ? PayslipItemResource::collection($salaryItems)->resolve($request) : [],
            'incentives' => $filter === 'salary' ? [] : $incentives->map(fn (Incentive $incentive): array => [
                'title' => $incentive->translated('title'),
                'type' => $incentive->type->value,
                'type_label' => $incentive->type->label(),
                'amount' => Format::money($incentive->amount),
                'approved_by' => $incentive->approved_by_name ?? $incentive->approver?->name,
                'approved_at' => Format::date($incentive->approved_at),
                'approval_text' => __('api.approved_by', ['name' => $incentive->approved_by_name ?? $incentive->approver?->name, 'date' => Format::date($incentive->approved_at)]),
            ])->values()->all(),
            'overtime' => in_array($filter, ['all', 'salary'], true) ? ['hours' => $hours, 'rate' => $rate, 'amount' => round($hours * $rate, 2)] : null,
        ];

        $total = $payslip?->earnings_total
            ?? round(collect($sections['salary'])->sum('amount') + $incentives->sum('amount') + ($sections['overtime']['amount'] ?? 0), 2);

        return ApiResponse::success([
            'month' => $month->format('Y-m'),
            'month_name' => Format::monthName($month),
            'total' => Format::money($total),
            'currency' => Settings::currency(),
            'year_to_date_incentives' => Format::money($yearToDate),
            'sections' => $sections,
        ]);
    }

    #[OA\Get(
        path: '/deductions',
        operationId: 'deductions',
        description: 'Total; legend (legal, installments, penalties); items with description and appealable flag; late allowance used/total; alerts ("You have 35 minutes of late allowance left", "No check-out on 17 September…").',
        summary: 'Deductions of a month',
        security: [['bearerAuth' => []]],
        tags: ['Salary'],
        parameters: [new LangHeader, new OA\Parameter(name: 'month', description: 'YYYY-MM', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: '2026-09'))],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'month', type: 'string', example: '2026-09'),
                new OA\Property(property: 'total', type: 'number', example: 1200),
                new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
                new OA\Property(property: 'legend', properties: [
                    new OA\Property(property: 'legal', type: 'number', example: 640),
                    new OA\Property(property: 'installments', type: 'number', example: 500),
                    new OA\Property(property: 'penalties', type: 'number', example: 60),
                ], type: 'object'),
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/PayslipItem')),
                new OA\Property(property: 'late_allowance', properties: [
                    new OA\Property(property: 'used_minutes', type: 'integer', example: 25),
                    new OA\Property(property: 'total_minutes', type: 'integer', example: 60),
                    new OA\Property(property: 'remaining_minutes', type: 'integer', example: 35),
                ], type: 'object'),
                new OA\Property(property: 'alerts', type: 'array', items: new OA\Items(type: 'string')),
            ]),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('ValidationError'),
        ],
    )]
    public function deductions(MonthRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user()->loadMissing('shift');
        $month = $this->month($request);
        $payslip = $this->payslipFor($employee, $month);

        /** @var Collection<int, PayslipItem> $items */
        $items = $payslip
            ? $payslip->activeItems->where('kind', PayslipItemKind::Deduction)->values()
            : collect($this->payroll->buildItems($employee, $month))
                ->filter(fn (array $item): bool => $item['kind'] === PayslipItemKind::Deduction)
                ->map(fn (array $item): PayslipItem => new PayslipItem($item))
                ->values();

        $sum = fn (array $categories): float => Format::money($items->filter(fn ($item): bool => in_array($item->category, $categories, true))->sum('amount'));

        $records = AttendanceRecord::query()->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $month->toDateString())->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->orderBy('date')->get();

        $allowance = Settings::int('late_allowance_minutes');
        $usedLate = (int) $records->sum('late_minutes');
        $alerts = [];

        if ($usedLate > 0 && $usedLate <= $allowance) {
            $alerts[] = __('api.late_allowance_left', ['minutes' => $allowance - $usedLate]);
        }

        foreach ($records->whereNotNull('check_in_at')->whereNull('check_out_at') as $record) {
            if (! $record->date->isToday()) {
                $alerts[] = __('api.no_checkout_on', ['date' => $record->date->locale(app()->getLocale())->translatedFormat('j F')]);
            }
        }

        // Penalties not yet on a payslip.
        if ($payslip === null) {
            Deduction::query()->active()->where('employee_id', $employee->id)->whereDate('month', $month->toDateString())->where('amount', 0)->get()
                ->each(function (Deduction $deduction) use (&$alerts): void {
                    $alerts[] = $deduction->translated('title').' · '.$deduction->translated('description');
                });
        }

        return ApiResponse::success([
            'month' => $month->format('Y-m'),
            'month_name' => Format::monthName($month),
            'total' => Format::money($items->sum('amount')),
            'currency' => Settings::currency(),
            'legend' => [
                'legal' => $sum([PayslipItemCategory::Legal]),
                'installments' => $sum([PayslipItemCategory::Installment]),
                'penalties' => $sum([PayslipItemCategory::Penalty, PayslipItemCategory::UnpaidLeave]),
            ],
            'items' => PayslipItemResource::collection($items)->resolve($request),
            'late_allowance' => [
                'used_minutes' => $usedLate,
                'total_minutes' => $allowance,
                'remaining_minutes' => max(0, $allowance - $usedLate),
            ],
            'alerts' => array_values($alerts),
        ]);
    }

    private function findPayslip(Employee $employee, int $year, int $month): Payslip
    {
        $payslip = $employee->payslips()
            ->with('period')
            ->whereHas('period', fn ($query) => $query->where('year', $year)->where('month', $month)->where('status', '!=', 'draft'))
            ->first();

        if ($payslip === null) {
            throw new ApiException('no_payslip', 404);
        }

        Gate::authorize('view', $payslip);

        return $payslip;
    }

    private function payslipFor(Employee $employee, CarbonImmutable $month): ?Payslip
    {
        return $employee->payslips()
            ->with(['period', 'activeItems'])
            ->whereHas('period', fn ($query) => $query->where('year', $month->year)->where('month', $month->month)->where('status', '!=', 'draft'))
            ->first();
    }

    private function month(MonthRequest $request): CarbonImmutable
    {
        return $request->filled('month')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfDay()
            : CarbonImmutable::now(Settings::timezone())->startOfMonth()->startOfDay();
    }
}
