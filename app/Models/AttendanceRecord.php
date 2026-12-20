<?php

namespace App\Models;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Scopes\CompanyScope;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One record per employee per day. "date" is the local date of the site;
 * check_in_at / check_out_at are stored in UTC.
 */
#[Fillable([
    'employee_id', 'date', 'shift_id', 'check_in_at', 'check_out_at', 'check_in_site_id', 'check_out_site_id',
    'check_in_method', 'check_out_method', 'check_in_lat', 'check_in_lng', 'check_in_accuracy', 'check_out_lat',
    'check_out_lng', 'check_out_accuracy', 'late_minutes', 'early_leave_minutes', 'worked_minutes', 'overtime_minutes',
    'status', 'leave_type_id', 'notes', 'edited_by', 'closed_at',
])]
#[ScopedBy([CompanyScope::class])]
class AttendanceRecord extends Model
{
    use HasFactory, LogsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'check_in_method' => AttendanceMethod::class,
            'check_out_method' => AttendanceMethod::class,
            'check_in_lat' => 'float',
            'check_in_lng' => 'float',
            'check_in_accuracy' => 'float',
            'check_out_lat' => 'float',
            'check_out_lng' => 'float',
            'check_out_accuracy' => 'float',
            'late_minutes' => 'integer',
            'early_leave_minutes' => 'integer',
            'worked_minutes' => 'integer',
            'overtime_minutes' => 'integer',
            'status' => AttendanceStatus::class,
            'closed_at' => 'datetime',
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
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<AttendanceSite, $this>
     */
    public function checkInSite(): BelongsTo
    {
        return $this->belongsTo(AttendanceSite::class, 'check_in_site_id');
    }

    /**
     * @return BelongsTo<AttendanceSite, $this>
     */
    public function checkOutSite(): BelongsTo
    {
        return $this->belongsTo(AttendanceSite::class, 'check_out_site_id');
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /**
     * The time zone this day is computed in: the check-in site's, or the company's.
     */
    public function timezone(): string
    {
        return $this->checkInSite?->timezone ?? Settings::timezone();
    }
}
