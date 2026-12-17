<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\CustodyItemResource;
use App\Filament\Resources\EmployeeResource;
use App\Models\CustodyItem;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Wizard\Step;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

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
        return [
            Step::make(__('Personal'))->icon('heroicon-o-user')->columns(2)->schema(EmployeeResource::personalFields()),
            Step::make(__('App account'))->icon('heroicon-o-device-phone-mobile')->columns(2)->schema(EmployeeResource::accountFields()),
            Step::make(__('Job'))->icon('heroicon-o-briefcase')->columns(2)->schema(EmployeeResource::jobFields()),
            Step::make(__('Salary'))->icon('heroicon-o-banknotes')->columns(2)
                ->visible(fn (): bool => EmployeeResource::canManageSalary())
                ->schema(EmployeeResource::salaryFields()),
            Step::make(__('Custody'))->icon('heroicon-o-computer-desktop')
                ->visible(fn (): bool => Gate::allows('create', CustodyItem::class))
                ->schema([
                    Repeater::make('custodyItems')->hiddenLabel()
                        ->relationship()
                        ->schema(CustodyItemResource::fields(withEmployee: false))
                        ->columns(2)
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addActionLabel(__('Hand over custody'))
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => CustodyItemResource::fillHandedBy($data)),
                ]),
        ];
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
