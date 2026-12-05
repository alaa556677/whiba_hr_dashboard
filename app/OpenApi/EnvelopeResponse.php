<?php

namespace App\OpenApi;

use Attribute;
use OpenApi\Attributes as OA;

/**
 * A success response in the API envelope, with "data" described by a schema reference,
 * a list of it, a paginated list of it, or inline properties.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class EnvelopeResponse extends OA\Response
{
    /**
     * @param  list<OA\Property>|null  $properties
     */
    public function __construct(
        ?string $schema = null,
        string $description = 'OK',
        int $status = 200,
        bool $list = false,
        bool $paginated = false,
        ?array $properties = null,
    ) {
        $ref = $schema ? "#/components/schemas/{$schema}" : null;

        $data = match (true) {
            $paginated => new OA\Property(property: 'data', properties: [
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: $ref)),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta'),
                ...($properties ?? []),
            ], type: 'object'),
            $list => new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: $ref)),
            $ref !== null => new OA\Property(property: 'data', ref: $ref),
            $properties !== null => new OA\Property(property: 'data', properties: $properties, type: 'object'),
            default => new OA\Property(property: 'data', type: 'object', nullable: true),
        };

        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\JsonContent(allOf: [
                new OA\Schema(ref: '#/components/schemas/Envelope'),
                new OA\Schema(properties: [$data]),
            ]),
        );
    }
}
