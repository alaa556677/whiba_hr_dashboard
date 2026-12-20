<?php

namespace App\Filament\Resources\AttendanceSiteResource\Pages;

use App\Filament\Resources\AttendanceSiteResource;
use App\Models\AttendanceSite;
use App\Services\Companies\CompanyAdminAccountService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;

class EditAttendanceSite extends EditRecord
{
    protected static string $resource = AttendanceSiteResource::class;

    /**
     * The company admin's username and password from the form, saved after the company.
     *
     * @var array{admin_username?: string|null, admin_password?: string|null}
     */
    protected array $adminAccount = [];

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->adminAccount = Arr::only($data, ['admin_username', 'admin_password']);

        return Arr::except($data, ['admin_username', 'admin_password']);
    }

    protected function afterSave(): void
    {
        /** @var AttendanceSite $company */
        $company = $this->record;

        if (array_key_exists('admin_username', $this->adminAccount)) {
            app(CompanyAdminAccountService::class)->sync($company, $this->adminAccount['admin_username'], $this->adminAccount['admin_password'] ?? null);
        }

        $this->data['admin_password'] = null;
    }
}
