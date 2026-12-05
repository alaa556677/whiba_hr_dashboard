<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * A reference to one of the shared error responses (Unauthenticated, Forbidden, NotFound,
 * ValidationError, TooManyRequests), optionally listing the business error codes it carries.
 */
class ErrorResponse extends OA\Response
{
    private const STATUS = [
        'Unauthenticated' => 401,
        'Forbidden' => 403,
        'NotFound' => 404,
        'ValidationError' => 422,
        'TooManyRequests' => 429,
    ];

    public function __construct(string $name, ?string $errorCodes = null)
    {
        if ($errorCodes === null) {
            parent::__construct(response: self::STATUS[$name], ref: "#/components/responses/{$name}");

            return;
        }

        parent::__construct(
            response: self::STATUS[$name],
            description: "Error codes: {$errorCodes}",
            content: new OA\JsonContent(ref: $name === 'ValidationError' ? '#/components/schemas/ValidationErrorEnvelope' : '#/components/schemas/ErrorEnvelope'),
        );
    }
}
