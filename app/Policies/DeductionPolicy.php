<?php

namespace App\Policies;

class DeductionPolicy extends ResourcePolicy
{
    protected string $resource = 'deductions';

    protected bool $ownedByEmployee = true;
}
