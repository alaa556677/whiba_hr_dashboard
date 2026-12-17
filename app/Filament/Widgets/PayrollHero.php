<?php

namespace App\Filament\Widgets;

use App\Enums\PayrollStatus;
use App\Filament\Resources\PayrollPeriodResource;
use App\Models\PayrollPeriod;
use App\Support\Settings;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

/**
 * The app's olive "hero" card for the latest payroll month.
 */
class PayrollHero extends Widget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static string $view = 'filament.widgets.payroll-hero';

    public static function canView(): bool
    {
        return Gate::allows('payroll.view') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $period = PayrollPeriod::query()->orderByDesc('year')->orderByDesc('month')->first();

        if ($period === null) {
            return ['period' => null];
        }

        $totals = $period->payslips()->selectRaw('count(*) as employees, sum(earnings_total) as earnings, sum(deductions_total) as deductions, sum(net) as net')->first();

        return [
            'period' => $period,
            'currency' => Settings::currency(),
            'employees' => (int) $totals->employees,
            'earnings' => (float) $totals->earnings,
            'deductions' => (float) $totals->deductions,
            'net' => (float) $totals->net,
            'daysToPay' => $period->status === PayrollStatus::Paid ? null : (int) now()->startOfDay()->diffInDays($period->pay_date, false),
            'url' => PayrollPeriodResource::getUrl('view', ['record' => $period]),
        ];
    }
}
