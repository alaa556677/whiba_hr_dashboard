<?php

namespace App\Services\Requests;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\EmployeeRequest;
use Carbon\CarbonImmutable;

/**
 * The texts the app shows for a request: title, one-line summary and the
 * current step ("With HR", "Awaiting direct manager").
 */
class RequestPresenter
{
    public function title(EmployeeRequest $request, ?string $locale = null): string
    {
        $locale = $this->locale($locale);
        $payload = $request->payload ?? [];

        return match ($request->type) {
            RequestType::Leave => (string) ($payload["leave_type_name_{$locale}"] ?? __('enums.request_type.leave', [], $locale)),
            RequestType::Permission => __('enums.permission_type.'.($payload['permission_type'] ?? 'during_shift'), [], $locale),
            RequestType::Mission => __('enums.request_type.mission', [], $locale).' · '.__('enums.mission_type.'.($payload['mission_type'] ?? 'internal'), [], $locale),
            RequestType::Complaint => (string) ($payload['title'] ?? __('enums.complaint_kind.'.($payload['kind'] ?? 'complaint'), [], $locale)),
            RequestType::DeductionAppeal => __('enums.request_type.deduction_appeal', [], $locale).' · '.($payload["item_title_{$locale}"] ?? ''),
            default => __('enums.request_type.'.$request->type->value, [], $locale),
        };
    }

    public function summary(EmployeeRequest $request, ?string $locale = null): string
    {
        $locale = $this->locale($locale);
        $payload = $request->payload ?? [];
        $date = fn (?string $value): string => $value ? CarbonImmutable::parse($value)->locale($locale)->translatedFormat('j M Y') : '';

        return match ($request->type) {
            RequestType::Leave => trans_choice('api.summary.days', (int) ceil((float) ($payload['days'] ?? 0)), ['count' => $payload['days'] ?? 0], $locale)
                .' · '.$date($payload['from_date'] ?? null).($payload['from_date'] === $payload['to_date'] ? '' : ' – '.$date($payload['to_date'] ?? null)),
            RequestType::Permission => $date($payload['date'] ?? null).' · '.($payload['from_time'] ?? '').' – '.($payload['to_time'] ?? ''),
            RequestType::Mission => $date($payload['date'] ?? null).(isset($payload['end_date']) && $payload['end_date'] ? ' – '.$date($payload['end_date']) : '')
                .(isset($payload['client']) ? ' · '.$payload['client'] : ''),
            RequestType::Correction => $date($payload['date'] ?? null).' · '.__('enums.missing_punch.'.($payload['missing_punch'] ?? 'check_in'), [], $locale).' '.($payload['actual_time'] ?? ''),
            RequestType::Certificate => __('enums.addressed_to.'.($payload['addressed_to'] ?? 'to_whom_it_may_concern'), [], $locale)
                .(isset($payload['entity_name']) && $payload['entity_name'] ? ' · '.$payload['entity_name'] : ''),
            RequestType::Advance => number_format((float) ($payload['amount'] ?? 0)).' · '.trans_choice('api.summary.installments', (int) ($payload['installments'] ?? 0), ['count' => $payload['installments'] ?? 0], $locale),
            RequestType::EarlyPayment => number_format((float) ($payload['amount'] ?? 0), 2).' · '.__('enums.early_payment_method.'.($payload['method'] ?? 'next_pay'), [], $locale),
            RequestType::Complaint => mb_strimwidth((string) ($payload['details'] ?? ''), 0, 80, '…'),
            RequestType::DeductionAppeal => number_format((float) ($payload['item_amount'] ?? 0), 2).' · '.__('enums.appeal_reason.'.($payload['reason'] ?? 'other'), [], $locale),
        };
    }

    public function currentStepLabel(EmployeeRequest $request, ?string $locale = null): ?string
    {
        $locale = $this->locale($locale);

        if ($request->status !== RequestStatus::Pending || $request->current_step === null) {
            return null;
        }

        return __('api.steps.'.$request->current_step->value, [], $locale);
    }

    private function locale(?string $locale): string
    {
        return ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
    }
}
