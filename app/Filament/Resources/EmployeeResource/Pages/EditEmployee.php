<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use App\Models\Employee;
use App\Services\Employees\EmployeeAccountService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    private bool $passwordChanged = false;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\ActionGroup::make(EmployeeResource::accountActions(Actions\Action::class)),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->passwordChanged = filled($data['password'] ?? null);

        return $data;
    }

    /**
     * A new password set by the admin logs the employee out of every device.
     */
    protected function afterSave(): void
    {
        if ($this->passwordChanged) {
            /** @var Employee $employee */
            $employee = $this->record;
            app(EmployeeAccountService::class)->logoutAllDevices($employee);
            $this->data['password'] = null;
        }
    }
}
