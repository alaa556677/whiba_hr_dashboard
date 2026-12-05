<?php

namespace App\Filament\Pages;

use App\Filament\Widgets;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * Home of the dashboard (spec 7.1): KPIs, payroll hero, pending requests and charts.
 */
class Dashboard extends BaseDashboard
{
    public static function getNavigationLabel(): string
    {
        return __('Dashboard');
    }

    public function getTitle(): string
    {
        return __('Dashboard');
    }

    public function getWidgets(): array
    {
        return [
            Widgets\KpiOverview::class,
            Widgets\PayrollHero::class,
            Widgets\PendingRequests::class,
            Widgets\AttendanceTrendChart::class,
            Widgets\LatenessByDepartmentChart::class,
            Widgets\LeaveUsageChart::class,
            Widgets\ExpiringDocuments::class,
            Widgets\OpenAdvances::class,
        ];
    }

    public function getColumns(): int|string|array
    {
        return ['md' => 2, 'xl' => 2];
    }
}
