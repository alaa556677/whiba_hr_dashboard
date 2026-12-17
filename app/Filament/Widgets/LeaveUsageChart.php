<?php

namespace App\Filament\Widgets;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Gate;

/**
 * Leave days used this year per leave type.
 */
class LeaveUsageChart extends ChartWidget
{
    protected static ?int $sort = 6;

    protected static ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return __('Leave usage – this year');
    }

    public static function canView(): bool
    {
        return Gate::allows('leave_balances.view') ?? false;
    }

    protected function getData(): array
    {
        $used = LeaveBalance::query()
            ->where('year', now()->year)
            ->groupBy('leave_type_id')
            ->selectRaw('leave_type_id, sum(used_days) as days')
            ->pluck('days', 'leave_type_id');

        $types = LeaveType::query()->whereIn('id', $used->keys())->pluck(LeaveType::localizedColumn(), 'id');

        return [
            'datasets' => [[
                'data' => $types->keys()->map(fn (int $id): float => (float) $used[$id])->all(),
                'backgroundColor' => ['#435629', '#6B7F4D', '#A3B286', '#34431F', '#C9D3B8', '#8A9A6C', '#E1E7D8'],
            ]],
            'labels' => $types->values()->all(),
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
