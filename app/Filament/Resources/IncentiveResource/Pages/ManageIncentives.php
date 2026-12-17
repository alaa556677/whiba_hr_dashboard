<?php

namespace App\Filament\Resources\IncentiveResource\Pages;

use App\Enums\IncentiveType;
use App\Filament\Resources\IncentiveResource;
use App\Filament\Support\Fields;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Incentive;
use App\Models\User;
use App\Services\Payroll\IncentiveService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ManageIncentives extends ManageRecords
{
    protected static string $resource = IncentiveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulk_add')
                ->label(__('Bulk add'))
                ->icon('heroicon-o-user-group')
                ->color('gray')
                ->visible(fn (): bool => Gate::allows('create', Incentive::class))
                ->form([
                    Select::make('target')->label(__('Employees'))->live()->required()->default('department')
                        ->options(['all' => __('All employees'), 'department' => __('A department'), 'employees' => __('Selected employees')]),
                    Select::make('department_id')->label(__('Department'))
                        ->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all())
                        ->visible(fn (Get $get): bool => $get('target') === 'department')->required(fn (Get $get): bool => $get('target') === 'department'),
                    Fields::employeePicker('employee_ids')->multiple()
                        ->visible(fn (Get $get): bool => $get('target') === 'employees')->required(fn (Get $get): bool => $get('target') === 'employees'),
                    Select::make('type')->label(__('Type'))->options(IncentiveType::options())->default(IncentiveType::Bonus->value)->required(),
                    TextInput::make('amount')->label(__('Amount per employee'))->numeric()->minValue(0.01)->required(),
                    TextInput::make('title_ar')->label(__('Title (Arabic)'))->required(),
                    TextInput::make('title_en')->label(__('Title (English)'))->required(),
                    DatePicker::make('month')->label(__('Payroll month'))->default(now()->startOfMonth())->required(),
                    Toggle::make('approve')->label(__('Approve now and notify'))
                        ->visible(fn (): bool => Gate::allows('incentives.approve')),
                ])
                ->action(function (array $data): void {
                    $ids = match ($data['target']) {
                        'all' => Employee::query()->active()->pluck('id')->all(),
                        'department' => Employee::query()->active()->where('department_id', $data['department_id'])->pluck('id')->all(),
                        default => array_map('intval', $data['employee_ids'] ?? []),
                    };

                    $created = app(IncentiveService::class)->bulkAdd(
                        $ids,
                        IncentiveType::from($data['type']),
                        $data['title_ar'],
                        $data['title_en'],
                        (float) $data['amount'],
                        CarbonImmutable::parse($data['month']),
                        User::current(),
                        (bool) ($data['approve'] ?? false),
                    );

                    Notification::make()->success()->title(__(':count added', ['count' => $created->count()]))->send();
                }),
            CreateAction::make()->mutateFormDataUsing(fn (array $data): array => [
                ...$data,
                'month' => CarbonImmutable::parse($data['month'])->startOfMonth()->toDateString(),
                'created_by' => Auth::id(),
            ]),
        ];
    }
}
