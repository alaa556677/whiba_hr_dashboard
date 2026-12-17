<?php

namespace App\Filament\Resources;

use App\Enums\DeductionCategory;
use App\Enums\ItemStatus;
use App\Filament\Resources\DeductionResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\PenaltyRule;
use App\Services\Attendance\PenaltyService;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Deductions & penalties (spec 7.12): automatic penalties from the rules and manual deductions.
 */
class DeductionResource extends BaseResource
{
    protected static ?string $model = Deduction::class;

    protected static ?string $navigationIcon = 'heroicon-o-minus-circle';

    protected static ?int $navigationSort = 73;

    protected static string $labelKey = 'Deduction';

    protected static string $pluralLabelKey = 'Deductions & penalties';

    protected static ?string $groupKey = 'Payroll';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Fields::employeeSelect()->required(),
            DatePicker::make('date')->label(__('Date'))->default(now())->required(),
            TextInput::make('amount')->label(__('Amount'))->numeric()->minValue(0)
                ->helperText(__('Or enter days: amount = basic salary ÷ 30 × days.')),
            TextInput::make('days')->label(__('Days'))->numeric()->minValue(0)->step(0.25),
            TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(150),
            TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(150),
            TextInput::make('description_ar')->label(__('Description (Arabic)'))->maxLength(255),
            TextInput::make('description_en')->label(__('Description (English)'))->maxLength(255),
            Toggle::make('is_appealable')->label(__('Employee can appeal'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'penaltyRule']))
            ->columns([
                TextColumn::make('date')->label(__('Date'))->date()->sortable(),
                Fields::employeeColumn(),
                TextColumn::make('category')->label(__('Category'))->badge()->color('gray'),
                TextColumn::make(Deduction::localizedColumn('title'))->label(__('Title'))
                    ->description(fn (Deduction $record): ?string => $record->translated('description'))
                    ->searchable(['title_ar', 'title_en']),
                TextColumn::make('action')->label(__('Action'))->badge()->color('warning')->placeholder('—')->toggleable(),
                TextColumn::make('amount')->label(__('Amount'))->numeric(2)->sortable()->color('danger'),
                TextColumn::make('status')->label(__('Status'))->badge(),
            ])
            ->defaultSort('date', 'desc')
            ->filters([
                SelectFilter::make('category')->label(__('Category'))->options(DeductionCategory::options()),
                SelectFilter::make('status')->label(__('Status'))->options(ItemStatus::options()),
                SelectFilter::make('penalty_rule_id')->label(__('Violation'))->options(fn (): array => PenaltyRule::query()->pluck(PenaltyRule::localizedColumn('violation'), 'id')->all()),
                Fields::employeeFilter(),
                Fields::departmentFilter(),
            ])
            ->headerActions([Exports::header(Deduction::class, 'deductions')])
            ->actions([
                Action::make('cancel')->label(__('Cancel'))->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Deduction $record): bool => $record->status === ItemStatus::Active && Gate::allows('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription(__('The deduction is removed from the next payroll generation.'))
                    ->action(fn (Deduction $record) => $record->update(['status' => ItemStatus::Cancelled])),
                Tables\Actions\EditAction::make()
                    ->visible(fn (Deduction $record): bool => $record->category === DeductionCategory::Manual)
                    ->mutateFormDataUsing(fn (array $data, Deduction $record): array => static::prepare($data, $record->employee)),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Exports::bulk(Deduction::class, 'deductions')])]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, ?Employee $employee = null): array
    {
        $employee ??= Employee::query()->find($data['employee_id'] ?? null);
        $date = CarbonImmutable::parse($data['date']);

        if (blank($data['amount'] ?? null) && filled($data['days'] ?? null) && $employee) {
            $data['amount'] = round(app(PenaltyService::class)->dailyRate($employee) * (float) $data['days'], 2);
        }

        return [
            ...$data,
            'amount' => (float) ($data['amount'] ?? 0),
            'month' => $date->startOfMonth()->toDateString(),
            'category' => DeductionCategory::Manual,
            'status' => ItemStatus::Active,
            'created_by' => Auth::id(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDeductions::route('/')];
    }
}
