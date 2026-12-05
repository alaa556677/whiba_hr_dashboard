<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_ar', 'name_en', 'date', 'description_ar', 'description_en'])]
class PublicHoliday extends Model
{
    use HasFactory, HasTranslations, LogsChanges;

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->translated('name'));
    }

    public static function isHoliday(\DateTimeInterface|string $date): bool
    {
        return static::query()->whereDate('date', $date)->exists();
    }
}
