<?php

namespace App\Http\Resources\Api;

use App\Models\PayslipItem;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PayslipItem
 */
class PayslipItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'code' => $this->code,
            'title' => $this->translated('title'),
            'description' => $this->translated('description'),
            'amount' => Format::money($this->amount),
            'quantity' => $this->quantity,
            'rate' => $this->rate,
            'is_appealable' => $this->canBeAppealed(),
            'status' => $this->status->value,
            'approved_at' => Format::date($this->approved_at),
        ];
    }
}
