<?php

namespace App\Policies;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;

class EmployeeNotificationPolicy extends ResourcePolicy
{
    protected string $resource = 'notifications';

    protected bool $ownedByEmployee = true;

    /**
     * Broadcasts (no employee) belong to everyone.
     */
    protected function belongsTo(Employee $employee, Model $model): bool
    {
        return $model->getAttribute('employee_id') === null || parent::belongsTo($employee, $model);
    }
}
