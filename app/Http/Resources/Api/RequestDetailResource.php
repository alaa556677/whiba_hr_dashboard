<?php

namespace App\Http\Resources\Api;

use App\Models\EmployeeRequest;
use App\Models\RequestStep;
use App\Support\Format;
use Illuminate\Http\Request;

/**
 * @mixin EmployeeRequest
 */
class RequestDetailResource extends RequestResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'payload' => $this->payload,
            'steps' => $this->steps->map(fn (RequestStep $step): array => [
                'step' => $step->step->value,
                'step_label' => $step->step->label(),
                'status' => $step->status->value,
                'status_label' => $step->status->label(),
                'note' => $step->note,
                'decided_at' => Format::dateTime($step->decided_at),
            ])->values()->all(),
            'decision_note' => $this->decision_note,
            'decided_at' => Format::dateTime($this->decided_at),
            'files' => collect($this->attachments ?? [])->map(fn (array $file, int $index): array => [
                'name' => $file['name'] ?? null,
                'mime' => $file['mime'] ?? null,
                'size' => $file['size'] ?? null,
                'download_url' => route('api.v1.requests.files', ['employeeRequest' => $this->id, 'index' => $index]),
            ])->values()->all(),
            'result_file_url' => $this->result_file ? route('api.v1.requests.result', ['employeeRequest' => $this->id]) : null,
        ]);
    }
}
