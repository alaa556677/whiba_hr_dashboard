<?php

namespace App\Policies;

class IncentivePolicy extends ResourcePolicy
{
    protected string $resource = 'incentives';

    protected bool $ownedByEmployee = true;
}
