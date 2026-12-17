<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Enums\LoanStatus;
use App\Enums\RequestStatus;
use App\Filament\Resources\EmployeeRequestResource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;

class KpiOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $today = CarbonImmutable::now(Settings::timezone())->toDateString();
        $active = Employee::query()->active()->count();
        $records = AttendanceRecord::query()->whereDate('date', $today)->get(['status', 'check_in_at']);
        $present = $records->whereNotNull('check_in_at')->count();
        $late = $records->where('status', AttendanceStatus::Late)->count();
        $absent = $records->where('status', AttendanceStatus::Absent)->count();
        $onLeave = $records->where('status', AttendanceStatus::OnLeave)->count();

        $pendingQuery = EmployeeRequestResource::getEloquentQuery()->where('status', RequestStatus::Pending);
        $pending = (clone $pendingQuery)->count();
        $awaitingMe = User::current() ? EmployeeRequestResource::actionableBy(EmployeeRequestResource::getEloquentQuery(), User::current())->count() : 0;

        $trend = collect(range(6, 0))->map(fn (int $days): int => AttendanceRecord::query()
            ->whereDate('date', CarbonImmutable::parse($today)->subDays($days)->toDateString())
            ->whereNotNull('check_in_at')->count())->all();

        $stats = [
            Stat::make(__('Active employees'), $active)->icon('heroicon-o-users'),
            Stat::make(__('Present today'), $present)
                ->description($active > 0 ? __(':percent% of employees', ['percent' => round($present / $active * 100)]) : null)
                ->chart($trend)->color('success')->icon('heroicon-o-check-circle'),
            Stat::make(__('Late today'), $late)->color('warning')->icon('heroicon-o-clock'),
            Stat::make(__('Absent / on leave'), $absent.' / '.$onLeave)->color('danger')->icon('heroicon-o-x-circle'),
            Stat::make(__('Pending requests'), $pending)
                ->description(__(':count awaiting you', ['count' => $awaitingMe]))
                ->color($awaitingMe > 0 ? 'warning' : 'gray')
                ->icon('heroicon-o-inbox-stack')
                ->url(EmployeeRequestResource::getUrl('index')),
        ];

        if (Gate::allows('loans.view')) {
            $stats[] = Stat::make(__('Open advances'), number_format((float) Loan::query()->where('status', LoanStatus::Active)->sum('remaining_amount')).' '.Settings::currency())
                ->description(__(':count active advances', ['count' => Loan::query()->where('status', LoanStatus::Active)->count()]))
                ->icon('heroicon-o-banknotes');
        }

        return $stats;
    }
}
