<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\EmployeeRequestResource;
use App\Filament\Support\Fields;
use App\Models\EmployeeRequest;
use App\Models\User;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class PendingRequests extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function getTableHeading(): string
    {
        return __('Requests awaiting you');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => EmployeeRequestResource::actionableBy(EmployeeRequestResource::getEloquentQuery(), User::current())->latest())
            ->paginated([5])
            ->columns([
                Fields::employeeColumn(),
                TextColumn::make('type')->label(__('Type'))->badge()->color('gray'),
                TextColumn::make('title')->label(__('Title'))->description(fn (EmployeeRequest $record): ?string => $record->summary),
                TextColumn::make('created_at')->label(__('Submitted'))->since(),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->label(__('Open'))->icon('heroicon-o-eye')
                    ->url(fn (EmployeeRequest $record): string => EmployeeRequestResource::getUrl('view', ['record' => $record])),
                EmployeeRequestResource::approveAction(Tables\Actions\Action::class),
                EmployeeRequestResource::rejectAction(Tables\Actions\Action::class),
            ])
            ->emptyStateHeading(__('Nothing is waiting for you'))
            ->emptyStateIcon('heroicon-o-check-badge');
    }
}
