<?php

namespace App\Console\Commands;

use App\Enums\NotificationCategory;
use App\Models\EmployeeDocument;
use App\Services\Notifications\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:expiry-alerts')]
#[Description('Notify employees whose documents expire soon (once per document)')]
class SendDocumentExpiryAlerts extends Command
{
    public function handle(NotificationService $notifications): int
    {
        $days = (int) config('hr.documents_expiry_alert_days', 30);
        $count = 0;

        EmployeeDocument::query()
            ->with('employee')
            ->whereNull('expiry_alerted_at')
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '>=', now()->toDateString())
            ->whereDate('expires_at', '<=', now()->addDays($days)->toDateString())
            ->each(function (EmployeeDocument $document) use ($notifications, &$count): void {
                if ($document->employee === null || ! $document->employee->isActive()) {
                    return;
                }

                $expires = CarbonImmutable::parse($document->expires_at);

                $notifications->notify($document->employee, NotificationCategory::General, 'document_expiring', [
                    'title' => ['ar' => $document->title_ar, 'en' => $document->title_en],
                    'month' => [
                        'ar' => $expires->locale('ar')->translatedFormat('F Y'),
                        'en' => $expires->locale('en')->translatedFormat('F Y'),
                    ],
                ], ['document_id' => $document->id]);

                $document->forceFill(['expiry_alerted_at' => now()])->save();
                $count++;
            });

        $this->components->info("{$count} expiry alerts sent.");

        return self::SUCCESS;
    }
}
