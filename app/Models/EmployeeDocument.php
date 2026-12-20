<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'employee_id', 'category', 'title_ar', 'title_en', 'file', 'mime', 'size', 'issued_at', 'expires_at',
    'uploaded_by_type', 'uploaded_by', 'expiry_alerted_at',
])]
#[ScopedBy([CompanyScope::class])]
class EmployeeDocument extends Model
{
    use HasFactory, HasTranslations, LogsChanges, SoftDeletes;

    public const UploadedByAdmin = 'admin';

    public const UploadedByEmployee = 'employee';

    /** Files live on this private disk; downloads go through the API or the dashboard. */
    public const Disk = 'local';

    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'size' => 'integer',
            'issued_at' => 'date',
            'expires_at' => 'date',
            'expiry_alerted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }
}
