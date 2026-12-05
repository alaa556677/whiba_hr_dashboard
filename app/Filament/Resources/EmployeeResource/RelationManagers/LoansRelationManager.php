<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\LoanResource;
use App\Models\Loan;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LoansRelationManager extends RelationManager
{
    protected static string $relationship = 'loans';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Advances');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('amount')->label(__('Amount'))->numeric(2),
                TextColumn::make('installments_count')->label(__('Installments')),
                TextColumn::make('monthly_installment')->label(__('Monthly installment'))->numeric(2),
                TextColumn::make('paid_amount')->label(__('Paid'))->numeric(2),
                TextColumn::make('remaining_amount')->label(__('Remaining'))->numeric(2),
                TextColumn::make('start_month')->label(__('Start month'))->date('Y-m'),
                TextColumn::make('status')->label(__('Status'))->badge(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Tables\Actions\Action::make('open')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Loan $record): string => LoanResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
