<?php

namespace App\Filament\Resources\LoanResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class InstallmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'installments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Installments');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('#'),
                TextColumn::make('month')->label(__('Month'))->date('m/Y'),
                TextColumn::make('amount')->label(__('Amount'))->numeric(2),
                TextColumn::make('status')->label(__('Status'))->badge(),
                TextColumn::make('paid_at')->label(__('Paid at'))->dateTime()->placeholder('—'),
                TextColumn::make('paid_method')->label(__('Method'))->placeholder('—'),
            ])
            ->defaultSort('month')
            ->paginated(false);
    }
}
