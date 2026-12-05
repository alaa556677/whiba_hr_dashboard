<?php

namespace App\Policies;

class LeaveBalancePolicy extends ResourcePolicy
{
    protected string $resource = 'leave_balances';

    protected bool $ownedByEmployee = true;
}
