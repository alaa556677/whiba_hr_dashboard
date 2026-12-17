<?php

namespace App\Filament\Resources\DeductionResource\Pages;

use App\Filament\Resources\DeductionResource;
use App\Filament\Support\Fields;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\PenaltyRule;
use App\Services\Attendance\PenaltyService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Gate;

class ManageDeductions extends ManageRecords
{
    protected static string $resource = DeductionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('apply_penalty')
                ->label(__('Apply penalty rule'))
                ->icon('heroicon-o-scale')
                ->color('gray')
                ->visible(fn (): bool => Gate::allows('create', Deduction::class))
                ->form([
                    Fields::employeePicker()->required(),
                    Select::make('rule')->label(__('Violation'))->required()
                        ->options(fn (): array => PenaltyRule::query()->where('is_active', true)->orderBy('sort')->pluck(PenaltyRule::localizedColumn('violation'), 'code')->all()),
                    DatePicker::make('date')->label(__('Date'))->default(now())->required(),
                ])
                ->action(function (array $data): void {
                    $deduction = app(PenaltyService::class)->apply(
                        Employee::query()->findOrFail($data['employee_id']),
                        $data['rule'],
                        CarbonImmutable::parse($data['date']),
                    );

                    Notification::make()->success()
                        ->title($deduction ? __('Penalty applied: :action', ['action' => $deduction->action?->label()]) : __('The rule is inactive'))
                        ->send();
                }),
            CreateAction::make()->mutateFormDataUsing(fn (array $data): array => DeductionResource::prepare($data)),
        ];
    }
}
