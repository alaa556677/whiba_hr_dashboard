<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\EmployeeDocumentResource;
use App\Models\EmployeeDocument;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Documents');
    }

    public function form(Form $form): Form
    {
        return $form->schema(EmployeeDocumentResource::fields(withEmployee: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns(EmployeeDocumentResource::columns(withEmployee: false))
            ->headerActions([
                Tables\Actions\CreateAction::make()->mutateFormDataUsing(fn (array $data): array => EmployeeDocumentResource::fillFileData($data)),
            ])
            ->actions([
                Tables\Actions\Action::make('download')->label(__('Download'))->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (EmployeeDocument $record): string => route('dashboard.documents.download', $record)),
                Tables\Actions\EditAction::make()->mutateFormDataUsing(fn (array $data): array => EmployeeDocumentResource::fillFileData($data)),
                Tables\Actions\DeleteAction::make(),
            ]);
    }
}
