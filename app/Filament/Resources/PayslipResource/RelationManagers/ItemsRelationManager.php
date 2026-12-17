<?php

namespace App\Filament\Resources\PayslipResource\RelationManagers;

use App\Enums\ItemStatus;
use App\Enums\PayslipItemCategory;
use App\Models\Payslip;
use App\Models\PayslipItem;
use App\Services\Payroll\PayrollService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Payslip lines. Lines added by hand survive regeneration; taxes and insurance
 * are recalculated by rebuilding the payslip after each change.
 */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Payslip items');
    }

    public function isReadOnly(): bool
    {
        /** @var Payslip $payslip */
        $payslip = $this->getOwnerRecord();

        return $payslip->period->isLocked() || ! Gate::allows('payroll.update');
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Select::make('category')->label(__('Category'))->required()
                ->options(collect(PayslipItemCategory::cases())
                    ->reject(fn (PayslipItemCategory $category): bool => in_array($category, [PayslipItemCategory::Salary, PayslipItemCategory::Legal, PayslipItemCategory::Installment], true))
                    ->mapWithKeys(fn (PayslipItemCategory $category): array => [$category->value => $category->label()])
                    ->all()),
            TextInput::make('amount')->label(__('Amount'))->numeric()->minValue(0.01)->required(),
            TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(150),
            TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(150),
            TextInput::make('description_ar')->label(__('Description (Arabic)'))->maxLength(255),
            TextInput::make('description_en')->label(__('Description (English)'))->maxLength(255),
            Toggle::make('is_appealable')->label(__('Employee can appeal')),
        ])->columns(2);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepare(array $data): array
    {
        $category = PayslipItemCategory::from($data['category']);

        return [
            ...$data,
            'kind' => $category->kind(),
            'code' => $data['code'] ?? 'manual_'.$category->value,
            'is_manual' => true,
            'status' => ItemStatus::Active,
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ];
    }

    private function rebuild(): void
    {
        /** @var Payslip $payslip */
        $payslip = $this->getOwnerRecord();
        app(PayrollService::class)->generateFor($payslip->period, $payslip->employee);
        $this->dispatch('$refresh');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('kind')->label(__('Kind'))->badge(),
                TextColumn::make('category')->label(__('Category'))->badge()->color('gray'),
                TextColumn::make(PayslipItem::localizedColumn('title'))->label(__('Title'))
                    ->description(fn (PayslipItem $record): ?string => $record->translated('description')),
                TextColumn::make('quantity')->label(__('Qty'))->placeholder('—'),
                TextColumn::make('amount')->label(__('Amount'))->numeric(2)
                    ->color(fn (PayslipItem $record): string => $record->kind->value === 'deduction' ? 'danger' : 'success'),
                TextColumn::make('status')->label(__('Status'))->badge(),
                IconColumn::make('is_manual')->label(__('Manual'))->boolean(),
            ])
            ->defaultSort('id')
            ->headerActions([
                Tables\Actions\CreateAction::make()->label(__('Add item'))
                    ->mutateFormDataUsing(fn (array $data): array => $this->prepare($data))
                    ->after(fn () => $this->rebuild()),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->visible(fn (PayslipItem $record): bool => $record->is_manual)
                    ->mutateFormDataUsing(fn (array $data): array => $this->prepare($data))
                    ->after(fn () => $this->rebuild()),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (PayslipItem $record): bool => $record->is_manual)
                    ->after(fn () => $this->rebuild()),
                Tables\Actions\Action::make('toggle')
                    ->label(fn (PayslipItem $record): string => $record->status === ItemStatus::Active ? __('Cancel') : __('Restore'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('gray')
                    ->visible(fn (PayslipItem $record): bool => ! $record->is_manual && $record->category !== PayslipItemCategory::Legal)
                    ->requiresConfirmation()
                    ->modalDescription(__('Regenerating the payroll restores generated items.'))
                    ->action(function (PayslipItem $record): void {
                        $record->update(['status' => $record->status === ItemStatus::Active ? ItemStatus::Cancelled : ItemStatus::Active]);
                        $record->payslip->recalculate();
                    }),
            ]);
    }
}
