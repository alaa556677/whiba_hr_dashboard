<?php

namespace App\Filament\Resources;

use App\Enums\DocumentCategory;
use App\Filament\Resources\EmployeeDocumentResource\Pages;
use App\Filament\Support\Exports;
use App\Filament\Support\Fields;
use App\Models\EmployeeDocument;
use App\Support\Format;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Employee documents (spec 7.15): contracts, IDs, certificates... with expiry dates.
 */
class EmployeeDocumentResource extends BaseResource
{
    protected static ?string $model = EmployeeDocument::class;

    protected static ?string $navigationIcon = 'heroicon-o-folder-open';

    protected static ?int $navigationSort = 60;

    protected static string $labelKey = 'Document';

    protected static string $pluralLabelKey = 'Documents';

    protected static ?string $groupKey = 'Documents & policy';

    /**
     * @return list<Component>
     */
    public static function fields(bool $withEmployee = true): array
    {
        return array_values(array_filter([
            $withEmployee ? Fields::employeeSelect()->required() : null,
            Select::make('category')->label(__('Category'))->options(DocumentCategory::options())->required(),
            TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(150),
            TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(150),
            DatePicker::make('issued_at')->label(__('Issued at')),
            DatePicker::make('expires_at')->label(__('Expires at')),
            FileUpload::make('file')->label(__('File'))->disk(EmployeeDocument::Disk)->directory('documents/admin')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)
                ->required()->columnSpanFull()->downloadable(false),
        ]));
    }

    /**
     * Fill mime and size from the uploaded file.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fillFileData(array $data): array
    {
        $disk = Storage::disk(EmployeeDocument::Disk);

        if (! empty($data['file']) && $disk->exists($data['file'])) {
            $data['mime'] = $disk->mimeType($data['file']);
            $data['size'] = $disk->size($data['file']);
        }

        $data['uploaded_by_type'] ??= EmployeeDocument::UploadedByAdmin;
        $data['uploaded_by'] ??= Auth::id();

        return $data;
    }

    /**
     * @return list<Column>
     */
    public static function columns(bool $withEmployee = true): array
    {
        return array_values(array_filter([
            $withEmployee ? Fields::employeeColumn() : null,
            TextColumn::make(EmployeeDocument::localizedColumn('title'))->label(__('Title'))->searchable(['title_ar', 'title_en']),
            TextColumn::make('category')->label(__('Category'))->badge()->color('gray'),
            TextColumn::make('size')->label(__('Size'))->formatStateUsing(fn ($state): string => Format::fileSize((int) $state)),
            TextColumn::make('expires_at')->label(__('Expires at'))->date()->sortable()
                ->color(fn (EmployeeDocument $record): ?string => match (true) {
                    $record->expires_at === null => null,
                    $record->expires_at->isPast() => 'danger',
                    $record->expires_at->lte(now()->addDays((int) config('hr.documents_expiry_alert_days', 30))) => 'warning',
                    default => null,
                }),
            TextColumn::make('uploaded_by_type')->label(__('Uploaded by'))
                ->formatStateUsing(fn (string $state): string => $state === EmployeeDocument::UploadedByEmployee ? __('Employee') : __('Admin'))->badge()->color('gray'),
            TextColumn::make('created_at')->label(__('Uploaded at'))->dateTime()->sortable(),
        ]));
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(static::columns())
            ->defaultSort('created_at', 'desc')
            ->filters([
                Fields::employeeFilter(),
                SelectFilter::make('category')->label(__('Category'))->options(DocumentCategory::options()),
                Filter::make('expiring')->label(__('Expiring within 30 days'))
                    ->query(fn (Builder $query) => $query->whereNotNull('expires_at')->whereDate('expires_at', '<=', now()->addDays((int) config('hr.documents_expiry_alert_days', 30)))),
            ])
            ->headerActions([Exports::header(EmployeeDocument::class, 'documents')])
            ->actions([
                Tables\Actions\Action::make('download')->label(__('Download'))->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (EmployeeDocument $record): string => route('dashboard.documents.download', $record)),
                Tables\Actions\EditAction::make()->mutateFormDataUsing(fn (array $data): array => static::fillFileData($data)),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make(), Exports::bulk(EmployeeDocument::class, 'documents')])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEmployeeDocuments::route('/')];
    }
}
