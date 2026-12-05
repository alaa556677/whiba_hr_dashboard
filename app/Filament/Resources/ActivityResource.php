<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityResource\Pages;
use App\Filament\Support\Exports;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

/**
 * Activity log (spec 7.20): who changed what and when, with old and new values.
 */
class ActivityResource extends BaseResource
{
    protected static ?string $model = Activity::class;

    protected static ?string $navigationIcon = 'heroicon-o-finger-print';

    protected static ?int $navigationSort = 94;

    protected static string $labelKey = 'Activity';

    protected static string $pluralLabelKey = 'Activity log';

    protected static ?string $groupKey = 'Administration';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function subjectLabel(?string $type): string
    {
        return $type ? __(str(class_basename($type))->headline()->toString()) : '—';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('causer'))
            ->columns([
                TextColumn::make('created_at')->label(__('Time'))->dateTime()->sortable(),
                TextColumn::make('causer.name')->label(__('By'))
                    ->getStateUsing(fn (Activity $record): string => $record->causer?->name ?? $record->causer?->full_name ?? __('System')),
                TextColumn::make('event')->label(__('Action'))->badge()
                    ->formatStateUsing(fn (?string $state): string => __(ucfirst((string) $state)))
                    ->color(fn (?string $state): string => match ($state) {
                        'created' => 'success',
                        'deleted' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('subject_type')->label(__('Record'))
                    ->formatStateUsing(fn (Activity $record): string => static::subjectLabel($record->subject_type).' #'.$record->subject_id),
                TextColumn::make('description')->label(__('Description'))->limit(50)->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('subject_type')->label(__('Record type'))
                    ->options(fn (): array => Activity::query()->distinct()->pluck('subject_type')->filter()->mapWithKeys(fn (string $type): array => [$type => static::subjectLabel($type)])->all()),
                SelectFilter::make('event')->label(__('Action'))->options(['created' => __('Created'), 'updated' => __('Updated'), 'deleted' => __('Deleted')]),
                Filter::make('date')->form([
                    DatePicker::make('from')->label(__('From')),
                    DatePicker::make('until')->label(__('Until')),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
                    ->when($data['until'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->headerActions([Exports::header(Activity::class, 'activity-log')])
            ->actions([Tables\Actions\ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $values = fn (string $key) => fn (Activity $record): array => collect($record->properties[$key] ?? [])
            ->map(fn ($value): string => is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE))
            ->all();

        return $infolist->schema([
            Section::make()->columns(4)->schema([
                TextEntry::make('created_at')->label(__('Time'))->dateTime(),
                TextEntry::make('causer')->label(__('By'))->getStateUsing(fn (Activity $record): string => $record->causer?->name ?? $record->causer?->full_name ?? __('System')),
                TextEntry::make('event')->label(__('Action'))->badge(),
                TextEntry::make('subject_type')->label(__('Record'))->formatStateUsing(fn (Activity $record): string => static::subjectLabel($record->subject_type).' #'.$record->subject_id),
            ]),
            Section::make()->columns(2)->schema([
                KeyValueEntry::make('old')->label(__('Before'))->getStateUsing($values('old')),
                KeyValueEntry::make('attributes')->label(__('After'))->getStateUsing($values('attributes')),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListActivities::route('/')];
    }
}
