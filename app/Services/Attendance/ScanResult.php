<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSite;
use Carbon\CarbonImmutable;

class ScanResult
{
    public const CheckIn = 'check_in';

    public const CheckOut = 'check_out';

    public function __construct(
        public AttendanceRecord $record,
        public string $type,
        public AttendanceSite $site,
        public CarbonImmutable $recordedAt,
        public bool $ignored = false,
    ) {}
}
