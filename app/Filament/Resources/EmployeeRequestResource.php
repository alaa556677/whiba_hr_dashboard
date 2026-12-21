<?php

namespace App\Filament\Resources;

use App\Enums\RequestStatus;
use App\Enums\RequestStepName;
use App\Enums\RequestType;
use App\Exceptions\ApiException;
use App\Filament\Resources\EmployeeRequestResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Leaves\LeaveService;
use App\Services\Requests\RequestService;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Requests inbox (spec 7.8): every request type, filtered by what the user may see,
 * with approve / reject on the step the user is allowed to decide.
 */
class EmployeeRequestResource extends BaseResource
{
    protected static ?string $model = EmployeeRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?int $navigationSort = 40;

    protected static string $labelKey = 'Request';

    protected static string $pluralLabelKey = 'Requests';

    protected static ?string $groupKey = 'Requests';

    public static function getNavigationBadge(): ?string
    {
        $user = User::current();

        if (! $user) {
            return null;
        }

        $count = static::actionableBy(static::getEloquentQuery(), $user)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /**
     * Requests the user may see: confidential ones need their own permission,
     * team-scoped managers only see their direct reports.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['employee.department', 'steps']);
        $user = User::current();

        if ($user === null || $user->isSuperAdmin()) {
            return $query;
        }

        if (! $user->can('requests.view_confidential')) {
            $query->where('is_confidential', false);
        }

        if ($user->isTeamScoped()) {
            $query->whereHas('employee', fn (Builder $query) => $query->where('manager_id', $user->employee_id ?? 0));
        }

        return $query;
    }

    /**
     * Pending requests whose current step this user may decide.
     *
     * @param  Builder<EmployeeRequest>  $query
     * @return Builder<EmployeeRequest>
     */
    public static function actionableBy(Builder $query, User $user): Builder
    {
        $query->where('status', RequestStatus::Pending);

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where(fn (Builder $query) => $query->where('current_step', RequestStepName::Manager)
                ->when(
                    ! $user->can('requests.approve_hr'),
                    fn (Builder $query) => $query->whereHas('employee', fn (Builder $query) => $query->where('manager_id', $user->employee_id ?? 0)),
                ));

            if ($user->can('requests.approve_hr')) {
                $query->orWhere('current_step', RequestStepName::Hr);
            }

            if ($user->can('requests.approve_finance')) {
                $query->orWhere('current_step', RequestStepName::Finance);
            }
        });
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label(__('Submitted'))->dateTime('H:i', Settings::timezone())->sortable()
                    ->description(fn (EmployeeRequest $record): string => $record->created_at->setTimezone(Settings::timezone())->format('d/m/Y')),
                Fields::employeeColumn()->sortable(false),
                TextColumn::make('type')->label(__('Type'))->badge()->color('gray'),
                TextColumn::make('category')->label(__('Category'))->badge()->color('info')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('title')->label(__('The request'))->description(fn (EmployeeRequest $record): ?string => $record->summary)->wrap()->searchable(),
                TextColumn::make('status')->label(__('Status'))->badge(),
                TextColumn::make('current_step')->label(__('Current step'))
                    ->formatStateUsing(fn (?RequestStepName $state): ?string => $state ? __('api.steps.'.$state->value) : null)
                    ->placeholder('—'),
                IconColumn::make('is_confidential')->label(__('Confidential'))->boolean()->trueIcon('heroicon-o-lock-closed')->falseIcon('')->toggleable(),
            ])
            ->recordClasses(fn (EmployeeRequest $record): ?string => $record->read_at === null ? 'font-bold' : null)
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(RequestStatus::options())->multiple(),
                SelectFilter::make('type')->label(__('Type'))->options(RequestType::options())->multiple(),
                Filter::make('awaiting_me')->label(__('Awaiting me'))->toggle()
                    ->query(fn (Builder $query) => ($user = User::current()) ? static::actionableBy($query, $user) : $query),
                Fields::employeeFilter(),
                Fields::departmentFilter(),
                Filter::make('submitted')->form([
                    DatePicker::make('from')->label(__('Submitted from')),
                    DatePicker::make('until')->label(__('Submitted until')),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
                    ->when($data['until'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->headerActions([Exports::header(EmployeeRequest::class, 'requests')])
            ->actions([
                Tables\Actions\ViewAction::make(),
                static::approveAction(Tables\Actions\Action::class),
                static::rejectAction(Tables\Actions\Action::class),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Exports::bulk(EmployeeRequest::class, 'requests')])]);
    }

    /**
     * @param  class-string<Tables\Actions\Action|Action>  $actionClass
     */
    public static function approveAction(string $actionClass): Tables\Actions\Action|Action
    {
        return $actionClass::make('approve')
            ->label(__('Approve'))
            ->icon('heroicon-o-check')
            ->color('success')
            ->visible(fn (EmployeeRequest $record): bool => Gate::allows('approve', $record))
            ->modalHeading(fn (EmployeeRequest $record): string => __('Approve request #:id', ['id' => $record->id]))
            ->form([
                Textarea::make('note')->label(__('Note (optional)'))->maxLength(1000),
            ])
            ->action(function (EmployeeRequest $record, array $data): void {
                static::run(fn () => app(RequestService::class)->approve($record, User::current(), $data['note'] ?? null), __('Request approved'));
            });
    }

    /**
     * @param  class-string<Tables\Actions\Action|Action>  $actionClass
     */
    public static function rejectAction(string $actionClass): Tables\Actions\Action|Action
    {
        return $actionClass::make('reject')
            ->label(__('Reject'))
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->visible(fn (EmployeeRequest $record): bool => Gate::allows('approve', $record))
            ->modalHeading(fn (EmployeeRequest $record): string => __('Reject request #:id', ['id' => $record->id]))
            ->form([
                Textarea::make('note')->label(__('Reason'))->required()->maxLength(1000),
            ])
            ->action(function (EmployeeRequest $record, array $data): void {
                static::run(fn () => app(RequestService::class)->reject($record, User::current(), $data['note']), __('Request rejected'));
            });
    }

    /**
     * Certificate requests: upload the issued file, or mark a stamped copy as ready.
     *
     * @return list<Action>
     */
    public static function certificateActions(): array
    {
        $isOpenCertificate = fn (EmployeeRequest $record): bool => $record->type === RequestType::Certificate
            && $record->status === RequestStatus::Approved
            && Gate::allows('requests.approve_hr');

        return [
            Action::make('upload_certificate')
                ->label(__('Upload certificate'))
                ->icon('heroicon-o-arrow-up-tray')
                ->visible($isOpenCertificate)
                ->form([
                    FileUpload::make('file')->label(__('File'))->disk('local')->directory('certificates')
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->required(),
                ])
                ->action(function (EmployeeRequest $record, array $data): void {
                    app(RequestService::class)->complete($record, $data['file']);
                    Notification::make()->success()->title(__('Certificate delivered'))->send();
                }),
            Action::make('mark_ready')
                ->label(__('Stamped copy ready'))
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible($isOpenCertificate)
                ->requiresConfirmation()
                ->action(function (EmployeeRequest $record): void {
                    app(RequestService::class)->complete($record);
                    Notification::make()->success()->title(__('The employee was notified'))->send();
                }),
        ];
    }

    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
        } catch (ApiException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->danger()->title(__('Something went wrong'))->body($exception->getMessage())->send();
        }
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make()->columns(4)->schema([
                TextEntry::make('employee.full_name')->label(__('Employee'))
                    ->url(fn (EmployeeRequest $record): ?string => $record->employee ? EmployeeResource::getUrl('view', ['record' => $record->employee]) : null)
                    ->color('primary'),
                TextEntry::make('employee.department.name_'.(app()->getLocale() === 'en' ? 'en' : 'ar'))->label(__('Department')),
                TextEntry::make('type')->label(__('Type'))->badge()->color('gray'),
                TextEntry::make('status')->label(__('Status'))->badge(),
                TextEntry::make('title')->label(__('Title'))->columnSpan(2),
                TextEntry::make('summary')->label(__('Summary'))->columnSpan(2),
                TextEntry::make('created_at')->label(__('Submitted'))->dateTime(),
                TextEntry::make('current_step')->label(__('Current step'))
                    ->formatStateUsing(fn (?RequestStepName $state): ?string => $state ? __('api.steps.'.$state->value) : null)->placeholder('—'),
                TextEntry::make('is_confidential')->label(__('Confidential'))->formatStateUsing(fn (bool $state): string => $state ? __('Yes') : __('No')),
                TextEntry::make('decision_note')->label(__('Decision note'))->placeholder('—'),
            ]),
            Section::make(__('Leave balance'))
                ->visible(fn (EmployeeRequest $record): bool => $record->type === RequestType::Leave)
                ->schema([
                    TextEntry::make('balance')->hiddenLabel()->html()->getStateUsing(fn (EmployeeRequest $record): HtmlString => static::balanceHtml($record)),
                ]),
            Section::make(__('Details'))->schema([
                KeyValueEntry::make('payload')->hiddenLabel()
                    ->keyLabel(__('Field'))->valueLabel(__('Value'))
                    ->getStateUsing(fn (EmployeeRequest $record): array => static::payloadForDisplay($record)),
            ]),
            Section::make(__('Attachments'))
                ->visible(fn (EmployeeRequest $record): bool => ! empty($record->attachments) || $record->result_file !== null)
                ->schema([
                    TextEntry::make('files')->hiddenLabel()->html()
                        ->getStateUsing(fn (EmployeeRequest $record): HtmlString => static::filesHtml($record)),
                ]),
            Section::make(__('Approval steps'))->schema([
                RepeatableEntry::make('steps')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('step')->label(__('Step'))->formatStateUsing(fn (RequestStepName $state): string => __('api.steps.'.$state->value)),
                    TextEntry::make('status')->label(__('Status'))->badge(),
                    TextEntry::make('user.name')->label(__('By'))->placeholder('—'),
                    TextEntry::make('decided_at')->label(__('At'))->dateTime()->placeholder('—'),
                    TextEntry::make('note')->label(__('Note'))->placeholder('—')->columnSpanFull(),
                ]),
            ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function payloadForDisplay(EmployeeRequest $record): array
    {
        $hidden = ['leave_type_name_ar', 'leave_type_name_en', 'item_title_ar', 'item_title_en', 'agree'];

        return collect($record->payload ?? [])
            ->except($hidden)
            ->mapWithKeys(fn ($value, string $key): array => [
                __(str($key)->replace('_', ' ')->ucfirst()->toString()) => match (true) {
                    is_bool($value) => $value ? __('Yes') : __('No'),
                    is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
                    default => (string) $value,
                },
            ])
            ->all();
    }

    private static function balanceHtml(EmployeeRequest $record): HtmlString
    {
        $leaveType = LeaveType::query()->where('code', $record->payloadValue('leave_type'))->first();

        if ($leaveType === null || ! $leaveType->has_balance) {
            return new HtmlString(e(__('This leave type has no balance.')));
        }

        $balance = app(LeaveService::class)->balance($record->employee, $leaveType);

        return new HtmlString(sprintf(
            '<span class="whiba-badge whiba-badge-success">%s: %s</span> <span class="whiba-badge whiba-badge-info">%s: %s</span> <span class="whiba-badge whiba-badge-gray">%s: %s</span> <span class="whiba-badge whiba-badge-warning">%s: %s</span>',
            e(__('Entitled')), $balance->entitled_days,
            e(__('Used')), $balance->used_days,
            e(__('Booked')), $balance->booked_days,
            e(__('Available')), $balance->available_days,
        ));
    }

    private static function filesHtml(EmployeeRequest $record): HtmlString
    {
        $links = collect($record->attachments ?? [])->map(fn (array $file, int $index): string => sprintf(
            '<a href="%s" target="_blank" class="whiba-badge whiba-badge-info">📎 %s</a>',
            e(route('dashboard.requests.file', [$record, $index])),
            e($file['name'] ?? __('Attachment').' '.($index + 1)),
        ));

        if ($record->result_file) {
            $links->push(sprintf('<a href="%s" target="_blank" class="whiba-badge whiba-badge-success">📄 %s</a>', e(route('dashboard.requests.result', $record)), e(__('Issued file'))));
        }

        return new HtmlString($links->join(' '));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployeeRequests::route('/'),
            'view' => Pages\ViewEmployeeRequest::route('/{record}'),
        ];
    }
}
