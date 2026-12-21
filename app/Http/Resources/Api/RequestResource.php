<?php

namespace App\Http\Resources\Api;

use App\Models\EmployeeRequest;
use App\Services\Requests\RequestPresenter;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeRequest
 */
class RequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $presenter = app(RequestPresenter::class);

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'category' => $this->type->category()->value,
            'category_label' => $this->type->category()->label(),
            'title' => $presenter->title($this->resource),
            'summary' => $presenter->summary($this->resource),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'current_step' => $this->current_step?->value,
            'current_step_label' => $presenter->currentStepLabel($this->resource),
            'is_confidential' => $this->is_confidential,
            'is_seen' => $this->read_at !== null,
            'created_at' => Format::dateTime($this->created_at),
        ];
    }
}
