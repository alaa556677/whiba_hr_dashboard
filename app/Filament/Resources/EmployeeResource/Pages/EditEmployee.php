<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Enums\EmployeeStatus;
use App\Filament\Resources\EmployeeResource;
use App\Models\Employee;
use App\Services\Employees\EmployeeAccountService;
use Filament\Actions;
use Filament\Notifications\Notification;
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
        /** @var Employee $employee */
        $employee = $this->record;

        if ($employee->status !== EmployeeStatus::Active && $warning = EmployeeResource::custodyWarning($employee)) {
            Notification::make()->warning()->title($warning)->persistent()->send();
        }

        if ($this->passwordChanged) {
            /** @var Employee $employee */
            $employee = $this->record;
            app(EmployeeAccountService::class)->logoutAllDevices($employee);
            $this->data['password'] = null;
        }
    }
}
