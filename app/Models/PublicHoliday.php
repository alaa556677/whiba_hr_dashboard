<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\LogsChanges;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A public holiday from "date" to "end_date"; a one-day holiday has no end date.
 *
 * @property Carbon $date
 * @property Carbon|null $end_date
 */
#[Fillable(['name_ar', 'name_en', 'date', 'end_date', 'is_paid', 'description_ar', 'description_en'])]
class PublicHoliday extends Model
{
    use HasFactory, HasTranslations, LogsChanges;

    protected static function booted(): void
    {
        static::saving(function (PublicHoliday $holiday): void {
            if ($holiday->end_date !== null && $holiday->end_date->lessThanOrEqualTo($holiday->date)) {
                $holiday->end_date = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'end_date' => 'date',
            'is_paid' => 'boolean',
        ];
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->translated('name'));
    }

    public function lastDate(): Carbon
    {
        return $this->end_date ?? $this->date;
    }

    public function daysCount(): int
    {
        return (int) $this->date->diffInDays($this->lastDate()) + 1;
    }

    /**
     * Every day of the holiday, as Y-m-d.
     *
     * @return list<string>
     */
    public function dates(): array
    {
        return array_map(
            fn ($date): string => $date->toDateString(),
            CarbonPeriod::create($this->date, $this->lastDate())->toArray(),
        );
    }

    /**
     * Holidays that have at least one day between $from and $to.
     *
     * @param  Builder<PublicHoliday>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface|string $from, \DateTimeInterface|string $to): void
    {
        $from = CarbonImmutable::parse($from)->toDateString();
        $to = CarbonImmutable::parse($to)->toDateString();

        $query->whereDate('date', '<=', $to)
            ->where(fn (Builder $query) => $query
                ->whereDate('end_date', '>=', $from)
                ->orWhere(fn (Builder $query) => $query->whereNull('end_date')->whereDate('date', '>=', $from)));
    }

    /**
     * Holidays that are not over yet on $date.
     *
     * @param  Builder<PublicHoliday>  $query
     */
    public function scopeNotEndedBy(Builder $query, \DateTimeInterface|string $date): void
    {
        $date = CarbonImmutable::parse($date)->toDateString();

        $query->where(fn (Builder $query) => $query
            ->whereDate('end_date', '>=', $date)
            ->orWhere(fn (Builder $query) => $query->whereNull('end_date')->whereDate('date', '>=', $date)));
    }

    /**
     * The holiday that covers $date, if any.
     */
    public static function covering(\DateTimeInterface|string $date): ?PublicHoliday
    {
        return static::query()->overlapping($date, $date)->orderBy('date')->first();
    }

    public static function isHoliday(\DateTimeInterface|string $date): bool
    {
        return static::query()->overlapping($date, $date)->exists();
    }

    /**
     * The holiday days between $from and $to, as Y-m-d.
     *
     * @return list<string>
     */
    public static function datesBetween(\DateTimeInterface|string $from, \DateTimeInterface|string $to): array
    {
        $from = CarbonImmutable::parse($from)->toDateString();
        $to = CarbonImmutable::parse($to)->toDateString();

        return static::query()->overlapping($from, $to)->get()
            ->flatMap(fn (PublicHoliday $holiday): array => $holiday->dates())
            ->filter(fn (string $date): bool => $date >= $from && $date <= $to)
            ->unique()
            ->values()
            ->all();
    }
}
