<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\CustodyItemResource;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CustodyItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'custodyItems';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Custody');
    }

    public function form(Form $form): Form
    {
        return $form->schema(CustodyItemResource::fields(withEmployee: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns(CustodyItemResource::columns(withEmployee: false))
            ->defaultSort('received_at', 'desc')
            ->headerActions([
                Tables\Actions\CreateAction::make()->label(__('Hand over custody to employee'))
                    ->mutateFormDataUsing(fn (array $data): array => CustodyItemResource::fillHandedBy($data)),
            ])
            ->actions(CustodyItemResource::rowActions());
    }
}
