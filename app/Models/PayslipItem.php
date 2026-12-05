<?php

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\PayslipItemCategory;
use App\Enums\PayslipItemKind;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'payslip_id', 'kind', 'category', 'code', 'title_ar', 'title_en', 'description_ar', 'description_en', 'amount',
    'quantity', 'rate', 'source_type', 'source_id', 'approved_by', 'approved_at', 'is_appealable', 'is_manual', 'status',
])]
class PayslipItem extends Model
{
    use HasFactory, HasTranslations, LogsChanges;

    protected function casts(): array
    {
        return [
            'kind' => PayslipItemKind::class,
            'category' => PayslipItemCategory::class,
            'amount' => 'float',
            'quantity' => 'float',
            'rate' => 'float',
            'approved_at' => 'datetime',
            'is_appealable' => 'boolean',
            'is_manual' => 'boolean',
            'status' => ItemStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Payslip, $this>
     */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Legal deductions (insurance, tax) can never be appealed.
     */
    public function canBeAppealed(): bool
    {
        return $this->is_appealable
            && $this->status === ItemStatus::Active
            && $this->kind === PayslipItemKind::Deduction
            && $this->category !== PayslipItemCategory::Legal;
    }
}
