<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Gate;

/**
 * Present / late / absent over the last 30 days.
 */
class AttendanceTrendChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected static ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return __('Attendance – last 30 days');
    }

    public static function canView(): bool
    {
        return Gate::allows('attendance.view') ?? false;
    }

    protected function getData(): array
    {
        $end = CarbonImmutable::now(Settings::timezone())->startOfDay();
        $start = $end->subDays(29);

        $rows = AttendanceRecord::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->get(['date', 'status', 'check_in_at'])
            ->groupBy(fn (AttendanceRecord $record): string => $record->date->toDateString());

        $days = collect(range(0, 29))->map(fn (int $offset): CarbonImmutable => $start->addDays($offset));
        $count = fn (callable $filter) => $days->map(fn (CarbonImmutable $day): int => ($rows[$day->toDateString()] ?? collect())->filter($filter)->count())->all();

        return [
            'datasets' => [
                [
                    'label' => __('Present'),
                    'data' => $count(fn (AttendanceRecord $record): bool => $record->check_in_at !== null),
                    'borderColor' => '#435629',
                    'backgroundColor' => 'rgba(67, 86, 41, .12)',
                    'fill' => true,
                    'tension' => .3,
                ],
                [
                    'label' => __('Late'),
                    'data' => $count(fn (AttendanceRecord $record): bool => $record->status === AttendanceStatus::Late),
                    'borderColor' => '#A3B286',
                    'borderDash' => [6, 4],
                    'backgroundColor' => 'transparent',
                    'tension' => .3,
                ],
                [
                    'label' => __('Absent'),
                    'data' => $count(fn (AttendanceRecord $record): bool => $record->status === AttendanceStatus::Absent),
                    'borderColor' => '#34431F',
                    'borderDash' => [2, 3],
                    'backgroundColor' => 'transparent',
                    'tension' => .3,
                ],
            ],
            'labels' => $days->map(fn (CarbonImmutable $day): string => $day->format('d/m'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
