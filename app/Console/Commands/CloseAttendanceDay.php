<?php

namespace App\Console\Commands;

use App\Services\Attendance\CloseDayService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:close-day {date? : Day to close (Y-m-d), yesterday by default}')]
#[Description('Close a day of attendance: absences, missing check-outs, lateness and penalties')]
class CloseAttendanceDay extends Command
{
    public function handle(CloseDayService $service): int
    {
        $date = $this->argument('date')
            ? CarbonImmutable::parse($this->argument('date'), Settings::timezone())
            : CarbonImmutable::now(Settings::timezone())->subDay();

        $stats = $service->close($date->startOfDay());

        $this->components->info("Closed {$date->toDateString()}");
        $this->components->twoColumnDetail('Records', (string) $stats['closed']);
        $this->components->twoColumnDetail('Absent', (string) $stats['absent']);
        $this->components->twoColumnDetail('Missing check-out', (string) $stats['missing_checkout']);
        $this->components->twoColumnDetail('Penalties', (string) $stats['penalties']);

        return self::SUCCESS;
    }
}
