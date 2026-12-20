<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\NotificationCategory;
use App\Exceptions\ApiException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScan;
use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Services\Notifications\NotificationService;
use App\Support\Geo;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Check-in / check-out by QR code. Never trusts the phone: the signature, code age,
 * position and site are checked on the server and the time is the server clock (spec 5).
 */
class AttendanceScanService
{
    public function __construct(
        private QrCodeService $qrCodes,
        private AttendanceCalculator $calculator,
        private NotificationService $notifications,
    ) {}

    /**
     * @param  array{code: string, latitude: float|int|string, longitude: float|int|string, accuracy: float|int|string, is_mocked: bool, client_time?: string|null}  $input
     * @param  array<string, mixed>  $deviceInfo
     *
     * @throws ApiException
     */
    public function scan(Employee $employee, array $input, array $deviceInfo = []): ScanResult
    {
        $now = CarbonImmutable::now()->utc();
        $latitude = (float) $input['latitude'];
        $longitude = (float) $input['longitude'];
        $accuracy = (float) $input['accuracy'];
        $site = null;
        $distance = null;

        // By reference: the site and distance are only known after verification.
        $log = function (string $result, ?AttendanceRecord $record = null) use ($employee, $input, $deviceInfo, $now, $latitude, $longitude, $accuracy, &$site, &$distance): AttendanceScan {
            return AttendanceScan::query()->create([
                'employee_id' => $employee->id,
                'site_id' => $site?->id,
                'code' => mb_substr($input['code'], 0, 2000),
                'client_time' => $input['client_time'] ?? null,
                'server_time' => $now,
                'lat' => $latitude,
                'lng' => $longitude,
                'accuracy' => $accuracy,
                'is_mocked' => (bool) $input['is_mocked'],
                'device_info' => $deviceInfo ?: null,
                'result' => $result,
                'distance_meters' => $distance,
                'attendance_record_id' => $record?->id,
            ]);
        };

        try {
            // The scan log knows three results only: accepted, invalid_code (a wrong code: forged, another
            // company's, or not usable now) and fake_location (any position that cannot be trusted). The app
            // still gets the precise message for each case.

            // 1 + 2. Signature and site (codes do not expire).
            $site = $this->qrCodes->verify($input['code'])['site'];

            // 3. Position: not mocked, accurate enough, inside the site radius.
            if ($site->latitude === null || $site->longitude === null) {
                throw new ApiException('invalid_code');
            }

            if ($input['is_mocked']) {
                throw new ApiException('fake_location');
            }

            $maxError = Settings::int('max_location_error_meters');
            if ($accuracy > $maxError) {
                throw new ApiException('fake_location', 422, ['meters' => $maxError], messageKey: 'weak_location');
            }

            $distance = (int) round(Geo::distanceMeters($latitude, $longitude, $site->latitude, $site->longitude));
            if ($distance > $site->radius_meters) {
                throw new ApiException('fake_location', 422, ['distance' => $distance], ['distance_meters' => $distance], messageKey: 'outside_site');
            }

            // 4. The employee may use this site.
            if (! $employee->canUseSite($site)) {
                throw new ApiException('invalid_code', messageKey: 'site_not_allowed');
            }

            // 5–7. Record with the server clock in the site's day.
            $result = DB::transaction(fn (): ScanResult => $this->record($employee, $site, $now, $latitude, $longitude, $accuracy));
        } catch (ApiException $exception) {
            $log($exception->errorCode);

            throw $exception;
        }

        $log(AttendanceScan::ResultAccepted, $result->record);

        if (! $result->ignored) {
            $this->notifyRecorded($employee, $result, $site);
        }

        return $result;
    }

    private function record(Employee $employee, AttendanceSite $site, CarbonImmutable $now, float $latitude, float $longitude, float $accuracy): ScanResult
    {
        $localDate = $now->setTimezone($site->timezone)->toDateString();

        $record = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $localDate)
            ->lockForUpdate()
            ->first()
            ?? new AttendanceRecord([
                'employee_id' => $employee->id,
                'date' => $localDate,
                'shift_id' => $employee->shift_id,
                'status' => AttendanceStatus::NoRecord,
            ]);

        $ignoreSeconds = Settings::int('scan_ignore_seconds');

        if ($record->check_in_at === null) {
            $record->fill([
                'check_in_at' => $now,
                'check_in_site_id' => $site->id,
                'check_in_method' => AttendanceMethod::Barcode,
                'check_in_lat' => $latitude,
                'check_in_lng' => $longitude,
                'check_in_accuracy' => $accuracy,
                'shift_id' => $record->shift_id ?? $employee->shift_id,
            ]);
            $record->setRelation('checkInSite', $site);
            $this->calculator->recompute($record);

            return new ScanResult($record, ScanResult::CheckIn, $site, $now);
        }

        if ($record->check_out_at !== null && $record->check_out_method !== AttendanceMethod::Barcode) {
            throw new ApiException('invalid_code', messageKey: 'already_checked_out');
        }

        $previous = CarbonImmutable::instance($record->check_out_at ?? $record->check_in_at);

        if (abs($previous->diffInSeconds($now)) < $ignoreSeconds) {
            $type = $record->check_out_at ? ScanResult::CheckOut : ScanResult::CheckIn;

            return new ScanResult($record, $type, $site, $previous, ignored: true);
        }

        $record->fill([
            'check_out_at' => $now,
            'check_out_site_id' => $site->id,
            'check_out_method' => AttendanceMethod::Barcode,
            'check_out_lat' => $latitude,
            'check_out_lng' => $longitude,
            'check_out_accuracy' => $accuracy,
        ]);
        $this->calculator->recompute($record);

        return new ScanResult($record, ScanResult::CheckOut, $site, $now);
    }

    private function notifyRecorded(Employee $employee, ScanResult $result, AttendanceSite $site): void
    {
        $time = $result->recordedAt->setTimezone($site->timezone)->format('H:i');

        $this->notifications->notify(
            $employee,
            NotificationCategory::Attendance,
            $result->type === ScanResult::CheckIn ? 'check_in_recorded' : 'check_out_recorded',
            ['time' => $time, 'site' => ['ar' => $site->name_ar, 'en' => $site->name_en]],
            ['attendance_record_id' => $result->record->id],
        );
    }
}
