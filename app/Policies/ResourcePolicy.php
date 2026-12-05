<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Dashboard users need the "{resource}.{action}" permission (editable per role in the
 * dashboard). Employees (mobile API) may only view what belongs to them.
 * Super admins pass every check through Gate::before.
 */
abstract class ResourcePolicy
{
    /** Permission prefix, e.g. "employees". */
    protected string $resource;

    /** Whether employees may view their own records of this model through the API. */
    protected bool $ownedByEmployee = false;

    public function viewAny(User $user): bool
    {
        return $user->can("{$this->resource}.view");
    }

    public function view(User|Employee $actor, Model $model): bool
    {
        if ($actor instanceof Employee) {
            return $this->ownedByEmployee && $this->belongsTo($actor, $model);
        }

        return $actor->can("{$this->resource}.view");
    }

    public function create(User $user): bool
    {
        return $user->can("{$this->resource}.create");
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can("{$this->resource}.update");
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->can("{$this->resource}.delete");
    }

    public function deleteAny(User $user): bool
    {
        return $user->can("{$this->resource}.delete");
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->can("{$this->resource}.delete");
    }

    public function restoreAny(User $user): bool
    {
        return $user->can("{$this->resource}.delete");
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function approve(User $user, ?Model $model = null): bool
    {
        return $user->can("{$this->resource}.approve");
    }

    public function export(User $user): bool
    {
        return $user->can("{$this->resource}.export");
    }

    protected function belongsTo(Employee $employee, Model $model): bool
    {
        return (int) $model->getAttribute('employee_id') === $employee->id;
    }
}
