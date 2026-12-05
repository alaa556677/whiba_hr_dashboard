<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * The admin sets the employee's app username and password; both are shown once after saving.
 */
class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    private string $password = '';

    public function getTitle(): string
    {
        return __('Add employee');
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
