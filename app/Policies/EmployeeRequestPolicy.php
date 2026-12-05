<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\User;
use App\Services\Requests\RequestService;
use Illuminate\Database\Eloquent\Model;

/**
 * Managers see only their team; confidential complaints are visible to HR only.
 */
class EmployeeRequestPolicy extends ResourcePolicy
{
    protected string $resource = 'requests';

    protected bool $ownedByEmployee = true;

    public function view(User|Employee $actor, Model $model): bool
    {
        if ($actor instanceof Employee) {
            return $this->belongsTo($actor, $model);
        }

        /** @var EmployeeRequest $model */
        if (! $actor->can('requests.view')) {
            return false;
        }

        if ($model->is_confidential && ! $actor->can('requests.view_confidential')) {
            return false;
        }

        return ! $actor->isTeamScoped()
            || ($actor->employee_id !== null && $model->employee?->manager_id === $actor->employee_id);
    }

    public function cancel(Employee $employee, EmployeeRequest $request): bool
    {
        return $this->belongsTo($employee, $request);
    }

    public function approve(User $user, ?Model $model = null): bool
    {
        return $model instanceof EmployeeRequest
            && $this->view($user, $model)
            && app(RequestService::class)->canAct($user, $model);
    }

    /**
     * Requests are created by employees in the app, never in the dashboard.
     */
    public function create(User $user): bool
    {
        return false;
    }
}
