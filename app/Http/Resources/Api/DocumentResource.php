<?php

namespace App\Http\Resources\Api;

use App\Models\EmployeeDocument;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeDocument
 */
class DocumentResource extends JsonResource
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
            'type' => $this->isPdf() ? 'PDF' : (str_starts_with((string) $this->mime, 'image/') ? 'Image' : 'File'),
            'mime' => $this->mime,
            'size' => $this->size,
            'size_label' => Format::fileSize($this->size),
            'date' => Format::date($this->issued_at ?? $this->created_at),
            'expires_at' => Format::date($this->expires_at),
            'uploaded_by' => $this->uploaded_by_type,
            'download_url' => route('api.v1.documents.download', ['document' => $this->id]),
        ];
    }
}
