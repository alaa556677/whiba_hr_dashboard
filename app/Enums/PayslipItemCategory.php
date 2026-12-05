<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PayslipItemCategory: string implements HasLabel
{
    use Concerns;

    case Salary = 'salary';
    case Allowance = 'allowance';
    case Incentive = 'incentive';
    case Bonus = 'bonus';
    case Overtime = 'overtime';
    case Legal = 'legal';
    case Installment = 'installment';
    case Penalty = 'penalty';
    case UnpaidLeave = 'unpaid_leave';

    public static function translationKey(): string
    {
        return 'payslip_item_category';
    }

    public function kind(): PayslipItemKind
    {
        return in_array($this, [self::Salary, self::Allowance, self::Incentive, self::Bonus, self::Overtime], true)
            ? PayslipItemKind::Earning
            : PayslipItemKind::Deduction;
    }
}
