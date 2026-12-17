<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Filament\Resources\EmployeeRequestResource;
use App\Models\EmployeeRequest;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class RequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'requests';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Requests');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->when(
                ! Gate::allows('requests.view_confidential'),
                fn ($query) => $query->where('is_confidential', false),
            ))
            ->columns([
                TextColumn::make('id')->label('#'),
                TextColumn::make('type')->label(__('Type'))->badge()->color('gray'),
                TextColumn::make('title')->label(__('Title'))->wrap(),
                TextColumn::make('status')->label(__('Status'))->badge(),
                TextColumn::make('created_at')->label(__('Submitted'))->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('type')->label(__('Type'))->options(RequestType::options()),
                SelectFilter::make('status')->label(__('Status'))->options(RequestStatus::options()),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (EmployeeRequest $record): string => EmployeeRequestResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
