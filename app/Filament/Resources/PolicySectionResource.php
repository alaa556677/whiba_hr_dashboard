<?php

namespace App\Filament\Resources;

use App\Enums\PolicyTab;
use App\Filament\Resources\PolicySectionResource\Pages;
use App\Models\PolicySection;
use App\Support\Settings;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Company policy (spec 7.16): sections in two tabs, shown in the app as HTML.
 */
class PolicySectionResource extends BaseResource
{
    protected static ?string $model = PolicySection::class;

    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?int $navigationSort = 61;

    protected static string $labelKey = 'Policy section';

    protected static string $pluralLabelKey = 'Company policy';

    protected static ?string $groupKey = 'Documents & policy';

    public static function form(Form $form): Form
    {
        $toolbar = ['bold', 'italic', 'underline', 'h2', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo'];

        return $form->schema([
            Select::make('tab')->label(__('Tab'))->options(PolicyTab::options())->default(PolicyTab::Internal->value)->required(),
            TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
            TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(150),
            TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(150),
            RichEditor::make('body_ar')->label(__('Text (Arabic)'))->toolbarButtons($toolbar)->extraInputAttributes(['dir' => 'rtl'])->columnSpanFull(),
            RichEditor::make('body_en')->label(__('Text (English)'))->toolbarButtons($toolbar)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort')->label('#')->sortable(),
                TextColumn::make('tab')->label(__('Tab'))->badge()->color('gray'),
                TextColumn::make(PolicySection::localizedColumn('title'))->label(__('Title'))->searchable(['title_ar', 'title_en']),
                TextColumn::make('updated_at')->label(__('Updated'))->since(),
            ])
            ->description(fn (): string => __('Policy version :version · updated :date', [
                'version' => Settings::get('policy_version'),
                'date' => Settings::get('policy_updated_at'),
            ]))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->filters([SelectFilter::make('tab')->label(__('Tab'))->options(PolicyTab::options())])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePolicySections::route('/')];
    }
}
