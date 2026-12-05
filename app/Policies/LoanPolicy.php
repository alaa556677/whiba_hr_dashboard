<?php

namespace App\Policies;

class LoanPolicy extends ResourcePolicy
{
    protected string $resource = 'loans';

    protected bool $ownedByEmployee = true;
}
