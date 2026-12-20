<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Wizard\Step;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Adding an employee walks through the profile one step at a time; the employee is saved only from the last step.
 * The admin sets the employee's app username and password; both are shown once after saving.
 */
class CreateEmployee extends CreateRecord
{
    use CreateRecord\Concerns\HasWizard;

    protected static string $resource = EmployeeResource::class;

    private string $password = '';

    public function getTitle(): string
    {
        return __('Add employee');
    }

    /**
     * @return list<Step>
     */
    public function getSteps(): array
    {
        return EmployeeResource::wizardSteps();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('Save employee'));
    }

    protected function handleRecordCreation(array $data): Model
    {
        $this->password = (string) $data['password'];

        return parent::handleRecordCreation($data);
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()->success()->persistent()
            ->title(__('Employee created'))
            ->body(__('App login: :username · password: :password', [
                'username' => $this->record->username,
                'password' => $this->password,
            ]));
    }
}
