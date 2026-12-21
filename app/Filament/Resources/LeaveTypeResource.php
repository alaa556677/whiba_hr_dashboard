<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveTypeResource\Pages;
use App\Filament\Support\Exports;
use App\Models\LeaveType;
use App\Services\Leaves\LeaveService;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Navigation\NavigationItem;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class LeaveTypeResource extends BaseResource
{
    protected static ?string $model = LeaveType::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 50;

    protected static string $labelKey = 'Leave type';

    protected static string $pluralLabelKey = 'Leave types';

    protected static ?string $groupKey = 'Leaves';

    /**
     * The sidebar entry stays highlighted on the public holidays tab too.
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item): NavigationItem => $item->isActiveWhen(fn (): bool => request()->routeIs(
                static::getRouteBaseName().'.*',
                PublicHolidayResource::getRouteBaseName().'.*',
            )),
            parent::getNavigationItems(),
        );
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Placeholder::make('leave_year_hint')->hiddenLabel()->columnSpanFull()
                ->content(fn (): HtmlString => static::leaveYearHintHtml()),
            Grid::make(2)->schema([
                TextInput::make('name_ar')->label(__('Name (Arabic)'))->required()->maxLength(100),
                TextInput::make('name_en')->label(__('Name (English)'))->required()->maxLength(100),
            ]),
            Grid::make(2)->schema([
                TextInput::make('yearly_days')->label(__('Yearly days'))->numeric()->minValue(0)->default(0)->required()
                    ->helperText(__('0 means no yearly balance')),
                TextInput::make('min_notice_days')->label(__('Minimum notice (days)'))->numeric()->minValue(0)->default(0),
            ]),
            Grid::make(1)->extraAttributes(['class' => 'whiba-toggle-stack'])->schema([
                Toggle::make('is_paid')->label(__('Paid'))->default(true)
                    ->hint(__('An unpaid leave is deducted from the salary')),
                Toggle::make('requires_attachment')->label(__('Attachment required')),
                Toggle::make('is_active')->label(__('Active'))->default(true),
            ]),
        ])->columns(1);
    }

    /**
     * "The yearly days are counted for 2026, from 1 January to 31 December …"
     */
    public static function leaveYearHint(): string
    {
        return __('The yearly days are counted for :year, from 1 January :year to 31 December :year. An employee hired during the year gets only the part left from the hire date.', [
            'year' => app(LeaveService::class)->currentLeaveYear(),
        ]);
    }

    /**
     * The hint in small grey text, for the page subheading and the top of the form.
     */
    public static function leaveYearHintHtml(): HtmlString
    {
        return new HtmlString('<span class="whiba-hint">'.e(static::leaveYearHint()).'</span>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('Code'))->badge()->color('gray'),
                TextColumn::make(LeaveType::localizedColumn())->label(__('Name'))->searchable(['name_ar', 'name_en']),
                TextColumn::make('yearly_days')->label(__('Yearly days')),
                TextColumn::make('min_notice_days')->label(__('Notice')),
                IconColumn::make('is_paid')->label(__('Paid'))->boolean(),
                IconColumn::make('requires_attachment')->label(__('Attachment'))->boolean(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->reorderable(false)
            ->headerActions([Exports::header(LeaveType::class, 'leave-types')])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaveTypes::route('/')];
    }
}
