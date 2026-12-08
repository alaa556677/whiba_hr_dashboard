<?php

namespace App\Models;

use App\Enums\ShiftPeriod;
use App\Models\Concerns\LogsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'period', 'start_time', 'end_time', 'work_days', 'grace_minutes'])]
class Shift extends Model
{
    use HasFactory, LogsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'period' => ShiftPeriod::class,
            'work_days' => 'array',
            'grace_minutes' => 'integer',
        ];
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * Start time as "HH:mm".
     */
    public function startsAt(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    /**
     * End time as "HH:mm".
     */
    public function endsAt(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }

    /**
     * @return list<int> Carbon day numbers (0 = Sunday)
     */
    public function workDays(): array
    {
        return array_map('intval', $this->work_days ?? []);
    }

    public function isWorkDay(int $dayOfWeek): bool
    {
        return in_array($dayOfWeek, $this->workDays(), true);
    }

    public function durationMinutes(): int
    {
        [$startHour, $startMinute] = array_map('intval', explode(':', $this->startsAt()));
        [$endHour, $endMinute] = array_map('intval', explode(':', $this->endsAt()));

        $minutes = ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute);

        return $minutes > 0 ? $minutes : $minutes + 24 * 60;
    }
}
