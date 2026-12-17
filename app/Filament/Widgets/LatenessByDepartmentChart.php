<?php

namespace App\Filament\Widgets;

use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Gate;

/**
 * Late minutes this month per department.
 */
class LatenessByDepartmentChart extends ChartWidget
{
    protected static ?int $sort = 5;

    protected static ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return __('Lateness by department – this month');
    }

    public static function canView(): bool
    {
        return Gate::allows('attendance.view') ?? false;
    }

    protected function getData(): array
    {
        $month = CarbonImmutable::now(Settings::timezone())->startOfMonth();

        $minutes = AttendanceRecord::query()
            ->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
            ->whereBetween('attendance_records.date', [$month->toDateString(), $month->endOfMonth()->toDateString().' 23:59:59'])
            ->groupBy('employees.department_id')
            ->selectRaw('employees.department_id as department_id, sum(attendance_records.late_minutes) as minutes')
            ->pluck('minutes', 'department_id');

        $departments = Department::query()->pluck(Department::localizedColumn(), 'id');

        return [
            'datasets' => [[
                'label' => __('Late minutes'),
                'data' => $departments->keys()->map(fn (int $id): int => (int) ($minutes[$id] ?? 0))->all(),
                'backgroundColor' => '#6B7F4D',
                'borderRadius' => 8,
            ]],
            'labels' => $departments->values()->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
