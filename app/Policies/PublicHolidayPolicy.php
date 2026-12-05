<?php

namespace App\Policies;

class PublicHolidayPolicy extends ResourcePolicy
{
    protected string $resource = 'public_holidays';
}
