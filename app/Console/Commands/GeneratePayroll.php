<?php

namespace App\Console\Commands;

use App\Services\Payroll\PayrollService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('payroll:generate {year? : Defaults to the current month} {month?}')]
#[Description('Create (or rebuild) the payslips of a payroll month')]
class GeneratePayroll extends Command
{
    public function handle(PayrollService $payroll): int
    {
        $year = (int) ($this->argument('year') ?: now()->year);
        $month = (int) ($this->argument('month') ?: now()->month);

        try {
            $count = $payroll->generate($payroll->periodFor($year, $month));
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$count} payslips generated for {$year}-{$month}.");

        return self::SUCCESS;
    }
}
