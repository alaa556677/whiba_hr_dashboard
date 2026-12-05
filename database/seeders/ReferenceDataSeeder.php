<?php

namespace Database\Seeders;

use App\Enums\PenaltyAction;
use App\Enums\PolicyTab;
use App\Models\LeaveType;
use App\Models\PenaltyRule;
use App\Models\PolicySection;
use App\Models\PublicHoliday;
use App\Models\TaxBracket;
use Illuminate\Database\Seeder;

/**
 * Data every installation needs: leave types, penalty rules (spec 4.9),
 * income tax brackets, company policy sections and public holidays.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->leaveTypes();
        $this->penaltyRules();
        $this->taxBrackets();
        $this->policy();
        $this->holidays();
    }

    private function leaveTypes(): void
    {
        $types = [
            [LeaveType::Annual, 'سنوية', 'Annual', 21, true, false, false, 3, true, true],
            [LeaveType::Casual, 'عارضة', 'Casual', 7, true, false, false, 0, true, true],
            [LeaveType::Sick, 'مرضية', 'Sick', 15, true, false, true, 0, false, true],
            [LeaveType::Unpaid, 'بدون أجر', 'Unpaid', 0, false, true, false, 0, false, false],
            [LeaveType::Emergency, 'طارئة', 'Emergency', 3, true, false, false, 0, false, true],
        ];

        foreach ($types as [$code, $ar, $en, $days, $paid, $deducts, $attachment, $notice, $halfDay, $hasBalance]) {
            LeaveType::query()->updateOrCreate(['code' => $code], [
                'name_ar' => $ar,
                'name_en' => $en,
                'yearly_days' => $days,
                'is_paid' => $paid,
                'deducts_from_salary' => $deducts,
                'requires_attachment' => $attachment,
                'min_notice_days' => $notice,
                'allows_half_day' => $halfDay,
                'has_balance' => $hasBalance,
                'is_active' => true,
            ]);
        }
    }

    private function penaltyRules(): void
    {
        $rules = [
            [PenaltyRule::Late, 'التأخير بعد استنفاد رصيد السماح', 'Lateness after the monthly allowance', PenaltyAction::Warning, PenaltyAction::QuarterDay, PenaltyAction::Day],
            [PenaltyRule::NoCheckout, 'عدم تسجيل الانصراف', 'No check-out', PenaltyAction::Warning, PenaltyAction::QuarterDay, PenaltyAction::QuarterDay],
            [PenaltyRule::Absence, 'الغياب بدون إذن', 'Absence without permission', PenaltyAction::Day, PenaltyAction::TwoDays, PenaltyAction::ThreeDays],
            [PenaltyRule::LeaveWithoutPermission, 'الانصراف المبكر بدون إذن', 'Leaving early without permission', PenaltyAction::Warning, PenaltyAction::QuarterDay, PenaltyAction::Day],
        ];

        foreach ($rules as $sort => [$code, $ar, $en, $first, $second, $third]) {
            PenaltyRule::query()->updateOrCreate(['code' => $code], [
                'violation_ar' => $ar,
                'violation_en' => $en,
                'first_action' => $first,
                'second_action' => $second,
                'third_action' => $third,
                'repeat_window_months' => 6,
                'sort' => $sort,
                'is_active' => true,
            ]);
        }
    }

    /**
     * Egyptian income tax brackets (yearly amounts).
     */
    private function taxBrackets(): void
    {
        if (TaxBracket::query()->exists()) {
            return;
        }

        $brackets = [[0, 40000, 0], [40000, 55000, 10], [55000, 70000, 15], [70000, 200000, 20], [200000, 400000, 22.5], [400000, 1200000, 25], [1200000, null, 27.5]];

        foreach ($brackets as $sort => [$from, $to, $rate]) {
            TaxBracket::query()->create(['from_amount' => $from, 'to_amount' => $to, 'rate' => $rate, 'sort' => $sort]);
        }
    }

    private function policy(): void
    {
        if (PolicySection::query()->exists()) {
            return;
        }

        $sections = [
            [PolicyTab::Internal, 'مواعيد العمل', 'Working hours',
                '<p>مواعيد العمل من الأحد إلى الخميس من 9 صباحًا حتى 5 مساءً. يُسجَّل الحضور والانصراف بمسح رمز QR في موقع العمل.</p>',
                '<p>Working hours are Sunday to Thursday, 9 am to 5 pm. Check in and out by scanning the QR code at the workplace.</p>'],
            [PolicyTab::Internal, 'التأخير', 'Lateness',
                '<p>لكل موظف رصيد سماح 60 دقيقة تأخير شهريًا. بعد استنفاده تُطبَّق لائحة الجزاءات.</p>',
                '<p>Every employee has a 60-minute monthly late allowance. After it is used, the penalty rules apply.</p>'],
            [PolicyTab::Internal, 'الإجازات', 'Leaves',
                '<ul><li>الإجازة السنوية 21 يومًا وتُطلب قبل 3 أيام على الأقل.</li><li>الإجازة العارضة 7 أيام.</li><li>الإجازة المرضية تتطلب تقريرًا طبيًا.</li></ul>',
                '<ul><li>Annual leave is 21 days, requested at least 3 days ahead.</li><li>Casual leave is 7 days.</li><li>Sick leave needs a medical report.</li></ul>'],
            [PolicyTab::Internal, 'الأذونات', 'Permissions',
                '<p>إذنان في الشهر بحد أقصى ساعتين لكل إذن.</p>',
                '<p>Two permissions a month, up to two hours each.</p>'],
            [PolicyTab::Internal, 'السلف', 'Advances',
                '<p>الحد الأقصى للسلفة 10,000 جنيه تُقسَّط على 3 أو 6 أو 10 أو 12 شهرًا، ويُخصم أول قسط من راتب الشهر التالي.</p>',
                '<p>The maximum advance is 10,000 EGP over 3, 6, 10 or 12 months; the first installment is deducted from next month\'s pay.</p>'],
            [PolicyTab::Penalties, 'لائحة الجزاءات', 'Penalty rules',
                '<p>تُحتسب المخالفات خلال 6 أشهر. الغياب بدون إذن: يوم، ثم يومان، ثم ثلاثة أيام. عدم تسجيل الانصراف: إنذار ثم ربع يوم.</p>',
                '<p>Violations count within 6 months. Absence without permission: one day, then two, then three days. No check-out: a warning, then a quarter day.</p>'],
            [PolicyTab::Penalties, 'التظلم', 'Appeals',
                '<p>يحق للموظف التظلم من أي خصم من خلال التطبيق خلال الشهر نفسه.</p>',
                '<p>Employees may appeal any deduction from the app within the same month.</p>'],
        ];

        foreach ($sections as $sort => [$tab, $titleAr, $titleEn, $bodyAr, $bodyEn]) {
            PolicySection::query()->create([
                'tab' => $tab, 'title_ar' => $titleAr, 'title_en' => $titleEn, 'body_ar' => $bodyAr, 'body_en' => $bodyEn, 'sort' => $sort,
            ]);
        }
    }

    private function holidays(): void
    {
        $holidays = [
            ['2026-01-07', 'عيد الميلاد المجيد', 'Coptic Christmas'],
            ['2026-01-25', 'عيد الشرطة وثورة 25 يناير', 'Police Day & January 25 Revolution'],
            ['2026-03-20', 'عيد الفطر', 'Eid al-Fitr'],
            ['2026-04-13', 'شم النسيم', 'Sham El-Nessim'],
            ['2026-04-25', 'عيد تحرير سيناء', 'Sinai Liberation Day'],
            ['2026-05-01', 'عيد العمال', 'Labour Day'],
            ['2026-05-27', 'عيد الأضحى', 'Eid al-Adha'],
            ['2026-06-30', 'ذكرى ثورة 30 يونيو', 'June 30 Revolution'],
            ['2026-07-23', 'عيد ثورة 23 يوليو', 'July 23 Revolution'],
            ['2026-08-26', 'المولد النبوي الشريف', 'Prophet\'s Birthday'],
            ['2026-10-06', 'عيد القوات المسلحة', 'Armed Forces Day'],
            ['2027-01-07', 'عيد الميلاد المجيد', 'Coptic Christmas'],
        ];

        foreach ($holidays as [$date, $ar, $en]) {
            if (! PublicHoliday::query()->whereDate('date', $date)->exists()) {
                PublicHoliday::query()->create(['date' => $date, 'name_ar' => $ar, 'name_en' => $en]);
            }
        }
    }
}
