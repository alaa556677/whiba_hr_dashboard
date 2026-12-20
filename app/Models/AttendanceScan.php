<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Raw log of every scan: accepted (a repeat within a minute too), invalid_code or fake_location.
 */
#[Fillable([
    'employee_id', 'site_id', 'code', 'client_time', 'server_time', 'lat', 'lng', 'accuracy', 'is_mocked',
    'device_info', 'result', 'distance_meters', 'attendance_record_id',
])]
#[ScopedBy([CompanyScope::class])]
class AttendanceScan extends Model
{
    use HasFactory;

    public const ResultAccepted = 'accepted';

    public const ResultInvalidCode = 'invalid_code';

    public const ResultFakeLocation = 'fake_location';

    protected function casts(): array
    {
        return [
            'server_time' => 'datetime',
            'lat' => 'float',
            'lng' => 'float',
            'accuracy' => 'float',
            'is_mocked' => 'boolean',
            'device_info' => 'array',
            'distance_meters' => 'integer',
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
     * @return BelongsTo<AttendanceSite, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(AttendanceSite::class, 'site_id');
    }

    /**
     * @return BelongsTo<AttendanceRecord, $this>
     */
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function isAccepted(): bool
    {
        return $this->result === self::ResultAccepted;
    }
}
