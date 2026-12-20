<?php

namespace App\Models;

use App\Enums\NotificationCategory;
use App\Models\Concerns\HasTranslations;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A notification shown in the app. employee_id null = broadcast to everyone;
 * broadcast reads are tracked per employee in employee_notification_reads.
 */
#[Fillable(['employee_id', 'category', 'title_ar', 'title_en', 'body_ar', 'body_en', 'data', 'read_at', 'sent_by', 'batch'])]
#[ScopedBy([CompanyScope::class])]
class EmployeeNotification extends Model
{
    use HasFactory, HasTranslations;

    protected function casts(): array
    {
        return [
            'category' => NotificationCategory::class,
            'data' => 'array',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /**
     * @return BelongsToMany<Employee, $this>
     */
    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_notification_reads')->withPivot('read_at');
    }

    /**
     * Notifications visible to an employee (their own and broadcasts after they joined),
     * with an "is_read" column.
     *
     * @param  Builder<EmployeeNotification>  $query
     */
    public function scopeVisibleTo(Builder $query, Employee $employee): void
    {
        $query
            ->where(function (Builder $query) use ($employee): void {
                $query->where('employee_id', $employee->id)
                    ->orWhere(function (Builder $query) use ($employee): void {
                        $query->whereNull('employee_id')->where('created_at', '>=', $employee->created_at);
                    });
            })
            ->select('employee_notifications.*')
            ->selectRaw(
                '(CASE WHEN employee_notifications.read_at IS NOT NULL OR EXISTS (SELECT 1 FROM employee_notification_reads r WHERE r.employee_notification_id = employee_notifications.id AND r.employee_id = ?) THEN 1 ELSE 0 END) AS is_read',
                [$employee->id],
            );
    }

    /**
     * @param  Builder<EmployeeNotification>  $query
     */
    public function scopeUnreadBy(Builder $query, Employee $employee): void
    {
        $query
            ->where(function (Builder $query) use ($employee): void {
                $query->where(fn (Builder $query) => $query->where('employee_id', $employee->id)->whereNull('read_at'))
                    ->orWhere(function (Builder $query) use ($employee): void {
                        $query->whereNull('employee_id')
                            ->where('created_at', '>=', $employee->created_at)
                            ->whereDoesntHave('readers', fn (Builder $query) => $query->where('employees.id', $employee->id));
                    });
            });
    }

    public function markReadBy(Employee $employee): void
    {
        if ($this->employee_id === null) {
            $this->readers()->syncWithoutDetaching([$employee->id => ['read_at' => now()]]);

            return;
        }

        if ($this->read_at === null) {
            $this->forceFill(['read_at' => now()])->save();
        }
    }
}
