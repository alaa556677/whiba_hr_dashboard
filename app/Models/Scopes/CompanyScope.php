<?php

namespace App\Models\Scopes;

use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits a company admin to their own company: only its employees, the records that belong to them
 * and the company itself. Everyone else (and the API, queue and console) is not limited.
 */
class CompanyScope implements Scope
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $companyId = User::currentScopedCompanyId();

        if ($companyId === null) {
            return;
        }

        match (true) {
            $model instanceof Employee => $builder->where($model->qualifyColumn('attendance_site_id'), $companyId),
            $model instanceof AttendanceSite => $builder->whereKey($companyId),
            default => $builder->whereIn(
                $model->qualifyColumn('employee_id'),
                Employee::query()->withoutGlobalScopes()->where('attendance_site_id', $companyId)->select('id'),
            ),
        };
    }
}
