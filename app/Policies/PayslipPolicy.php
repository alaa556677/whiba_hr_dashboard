<?php

namespace App\Policies;

class PayslipPolicy extends ResourcePolicy
{
    protected string $resource = 'payslips';

    protected bool $ownedByEmployee = true;
}
