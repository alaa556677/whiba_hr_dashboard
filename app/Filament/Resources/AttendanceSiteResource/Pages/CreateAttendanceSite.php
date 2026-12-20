<?php

namespace App\Filament\Resources\AttendanceSiteResource\Pages;

use App\Filament\Resources\AttendanceSiteResource;
use App\Models\AttendanceSite;
use App\Services\Companies\CompanyAdminAccountService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;

class CreateAttendanceSite extends CreateRecord
{
    protected static string $resource = AttendanceSiteResource::class;

    /**
     * The company admin's username and password from the form, saved after the company.
     *
     * @var array{admin_username?: string|null, admin_password?: string|null}
     */
    protected array $adminAccount = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->adminAccount = Arr::only($data, ['admin_username', 'admin_password']);

        return Arr::except($data, ['admin_username', 'admin_password']);
    }

    protected function afterCreate(): void
    {
        /** @var AttendanceSite $company */
        $company = $this->record;

        app(CompanyAdminAccountService::class)->sync($company, $this->adminAccount['admin_username'] ?? null, $this->adminAccount['admin_password'] ?? null);
    }
}
