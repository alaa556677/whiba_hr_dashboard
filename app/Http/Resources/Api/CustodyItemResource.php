<?php

namespace App\Http\Resources\Api;

use App\Models\CustodyItem;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustodyItem
 */
class CustodyItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->translated('name'),
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'serial_number' => $this->serial_number,
            'received_at' => Format::date($this->received_at),
            'condition' => $this->condition->value,
            'condition_label' => $this->condition->label(),
        ];
    }
}
