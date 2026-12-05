<?php

namespace App\Models;

use App\Enums\PolicyTab;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tab', 'title_ar', 'title_en', 'body_ar', 'body_en', 'sort'])]
class PolicySection extends Model
{
    use HasFactory, HasTranslations, LogsChanges;

    protected function casts(): array
    {
        return [
            'tab' => PolicyTab::class,
            'sort' => 'integer',
        ];
    }
}
