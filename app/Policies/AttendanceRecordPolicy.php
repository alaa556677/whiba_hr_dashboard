<?php

namespace App\Policies;

class AttendanceRecordPolicy extends ResourcePolicy
{
    protected string $resource = 'attendance';

    protected bool $ownedByEmployee = true;
}
