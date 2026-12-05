<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * The Accept-Language header parameter documented on every route.
 */
class LangHeader extends OA\Parameter
{
    public function __construct()
    {
        parent::__construct(ref: '#/components/parameters/AcceptLanguage');
    }
}
