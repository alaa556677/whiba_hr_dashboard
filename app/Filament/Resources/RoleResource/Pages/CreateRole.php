<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = parent::handleRecordCreation([...$data, 'guard_name' => 'web']);
        RoleResource::syncPermissions($role, $this->form->getRawState());

        return $role;
    }
}
