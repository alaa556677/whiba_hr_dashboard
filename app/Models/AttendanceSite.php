<?php

namespace App\Models;

use App\Enums\QrMode;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable(['name_ar', 'name_en', 'address', 'latitude', 'longitude', 'radius_meters', 'timezone', 'is_active', 'qr_mode', 'qr_rotation_seconds'])]
#[Hidden(['qr_secret'])]
#[ScopedBy([CompanyScope::class])]
class AttendanceSite extends Model
{
    use HasFactory, HasTranslations, LogsChanges, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (AttendanceSite $site): void {
            $site->uuid ??= (string) Str::uuid();
            $site->qr_secret ??= Str::random(64);
            $site->qr_version ??= 1;
            $site->qr_mode ??= QrMode::Rotating;
            $site->qr_rotation_seconds ??= 30;
        });
    }

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_meters' => 'integer',
            'is_active' => 'boolean',
            'qr_mode' => QrMode::class,
            'qr_version' => 'integer',
            'qr_rotation_seconds' => 'integer',
        ];
    }

    /**
     * The employees of this company: the only ones allowed to scan its QR code.
     *
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * The dashboard account that manages this company (signs in with a username, sees only this company).
     *
     * @return HasOne<User, $this>
     */
    public function adminUser(): HasOne
    {
        return $this->hasOne(User::class, 'attendance_site_id')->oldestOfMany();
    }

    /**
     * @param  Builder<AttendanceSite>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->translated('name'));
    }

    /**
     * New secret: every printed or displayed code stops working.
     */
    public function regenerateSecret(): void
    {
        $this->forceFill([
            'qr_secret' => Str::random(64),
            'qr_version' => $this->qr_version + 1,
        ])->save();
    }
}
