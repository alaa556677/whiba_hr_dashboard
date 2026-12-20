<?php

namespace App\Filament\Resources;

use App\Enums\NotificationCategory;
use App\Filament\Resources\EmployeeNotificationResource\Pages;
use App\Filament\Support\Exports;
use App\Models\EmployeeNotification;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Notifications sent to the app (spec 7.17): automatic ones and those sent by admins.
 */
class EmployeeNotificationResource extends BaseResource
{
    protected static ?string $model = EmployeeNotification::class;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 23;

    protected static string $labelKey = 'Notification';

    protected static string $pluralLabelKey = 'Messages & notifications';

    protected static ?string $groupKey = 'Organization';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'sender'])->withCount('readers'))
            ->columns([
                TextColumn::make('created_at')->label(__('Sent'))->dateTime()->sortable(),
                TextColumn::make('employee.first_name')->label(__('To'))
                    ->formatStateUsing(fn (EmployeeNotification $record): string => $record->employee?->full_name ?? __('All employees'))
                    ->placeholder(__('All employees'))
                    ->searchable(['first_name', 'last_name']),
                TextColumn::make('category')->label(__('Category'))->badge()->color('gray'),
                TextColumn::make(EmployeeNotification::localizedColumn('title'))->label(__('Title'))
                    ->description(fn (EmployeeNotification $record): ?string => str($record->translated('body'))->limit(80)->toString())
                    ->searchable(['title_ar', 'title_en']),
                TextColumn::make('read_at')->label(__('Read'))
                    ->getStateUsing(fn (EmployeeNotification $record): string => $record->employee_id
                        ? ($record->read_at ? __('Yes') : __('No'))
                        : __(':count readers', ['count' => $record->readers_count]))
                    ->badge()->color('gray'),
                TextColumn::make('sender.name')->label(__('Sent by'))->placeholder(__('System'))->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('category')->label(__('Category'))->options(NotificationCategory::options()),
                TernaryFilter::make('manual')->label(__('Sent by an admin'))->nullable()->attribute('sent_by'),
            ])
            ->headerActions([Exports::header(EmployeeNotification::class, 'notifications')])
            ->actions([Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListEmployeeNotifications::route('/')];
    }
}
