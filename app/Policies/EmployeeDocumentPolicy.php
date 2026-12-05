<?php

namespace App\Policies;

class EmployeeDocumentPolicy extends ResourcePolicy
{
    protected string $resource = 'documents';

    protected bool $ownedByEmployee = true;
}
