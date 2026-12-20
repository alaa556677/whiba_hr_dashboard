<?php

namespace App\Services\Companies;

use App\Models\AttendanceSite;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates and updates the dashboard account of a company admin: a user with the "company admin" role,
 * tied to the company, who signs in with a username and manages only that company's employees.
 */
class CompanyAdminAccountService
{
    /**
     * Creates the account the first time a username is given, and afterwards changes its username or password.
     * An empty password keeps the current one. Returns the account, or null when the company has none.
     */
    public function sync(AttendanceSite $company, ?string $username, ?string $password): ?User
    {
        $account = $company->adminUser()->first();

        if ($account === null && blank($username)) {
            return null;
        }

        return DB::transaction(function () use ($company, $account, $username, $password): User {
            $account ??= new User([
                'attendance_site_id' => $company->id,
                'is_active' => true,
                'locale' => 'ar',
            ]);

            $account->name = $company->name_ar ?: $company->name_en;

            if (filled($username)) {
                $account->username = $username;
            }

            if (filled($password)) {
                $account->password = $password;
            }

            $account->save();
            $account->syncRoles([User::RoleCompanyAdmin]);

            return $account;
        });
    }
}
