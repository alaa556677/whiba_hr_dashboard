<?php

namespace App\Http\Resources\Api;

use App\Models\EmployeeNotification;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'title' => $this->translated('title'),
            'body' => $this->translated('body'),
            'data' => $this->data ?? (object) [],
            'is_read' => (bool) ($this->is_read ?? $this->read_at !== null),
            'created_at' => Format::dateTime($this->created_at),
            'time_ago' => $this->created_at?->locale(app()->getLocale())->diffForHumans(),
        ];
    }
}
