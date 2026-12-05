<?php

namespace App\Console\Commands;

use App\Enums\NotificationCategory;
use App\Models\PublicHoliday;
use App\Services\Notifications\NotificationService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('holidays:upcoming-alerts')]
#[Description('Tell every employee about a public holiday a few days before it')]
class SendHolidayAlerts extends Command
{
    public function handle(NotificationService $notifications): int
    {
        $date = CarbonImmutable::now(Settings::timezone())->addDays((int) config('hr.holidays_alert_days', 3))->toDateString();
        $holidays = PublicHoliday::query()->whereDate('date', $date)->get();

        foreach ($holidays as $holiday) {
            $texts = [];

            foreach (['ar', 'en'] as $locale) {
                $replace = [
                    'name' => $holiday->{"name_{$locale}"},
                    'date' => CarbonImmutable::parse($holiday->date)->locale($locale)->translatedFormat('l j F'),
                ];
                $texts["title_{$locale}"] = __('notifications.holiday_coming.title', $replace, $locale);
                $texts["body_{$locale}"] = __('notifications.holiday_coming.body', $replace, $locale);
            }

            $notifications->send(null, NotificationCategory::Leaves, $texts, ['holiday_id' => $holiday->id]);
        }

        $this->components->info("{$holidays->count()} holiday alerts sent.");

        return self::SUCCESS;
    }
}
