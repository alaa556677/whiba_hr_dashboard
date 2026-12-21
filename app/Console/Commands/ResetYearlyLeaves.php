<?php

namespace App\Console\Commands;

use App\Services\Leaves\LeaveService;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leaves:yearly-reset {year? : The new year, the current year by default} {--carry=0 : Maximum annual leave days carried over}')]
#[Description('Create the leave balances of a new year with an optional carry-over')]
class ResetYearlyLeaves extends Command
{
    public function handle(LeaveService $leaves): int
    {
        $year = (int) ($this->argument('year') ?: now()->year);

        // The 1 January run leaves alone a year HR already opened with "Renew yearly leaves" (and its carry-over).
        if (! $this->argument('year') && (int) Settings::get('leave_year', 0) >= $year) {
            $this->components->info("The leave year {$year} is already open.");

            return self::SUCCESS;
        }

        $count = $leaves->yearlyReset($year, (float) $this->option('carry'));

        $this->components->info("{$count} leave balances created or updated for {$year}.");

        return self::SUCCESS;
    }
}
