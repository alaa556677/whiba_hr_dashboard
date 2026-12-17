<?php

namespace App\Policies;

class CustodyItemPolicy extends ResourcePolicy
{
    protected string $resource = 'custody';

    protected bool $ownedByEmployee = true;
}
