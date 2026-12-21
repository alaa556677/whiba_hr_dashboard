<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RequestType: string implements HasLabel
{
    use Concerns;

    case Leave = 'leave';
    case Permission = 'permission';
    case Mission = 'mission';
    case Correction = 'correction';
    case Certificate = 'certificate';
    case Advance = 'advance';
    case EarlyPayment = 'early_payment';
    case Complaint = 'complaint';
    case DeductionAppeal = 'deduction_appeal';

    public static function translationKey(): string
    {
        return 'request_type';
    }

    /**
     * The approval steps of this request type, in order (spec 4.5).
     *
     * @return list<RequestStepName>
     */
    public function steps(bool $isConfidential = false): array
    {
        return match ($this) {
            self::Leave, self::Correction => [RequestStepName::Manager, RequestStepName::Hr],
            self::Permission, self::Mission => [RequestStepName::Manager],
            self::Certificate, self::DeductionAppeal => [RequestStepName::Hr],
            self::Advance => [RequestStepName::Manager, RequestStepName::Finance],
            self::EarlyPayment => [RequestStepName::Finance],
            self::Complaint => $isConfidential ? [RequestStepName::Hr] : [RequestStepName::Manager, RequestStepName::Hr],
        };
    }

    public function category(): RequestCategory
    {
        return match ($this) {
            self::Leave, self::Permission, self::Mission, self::Correction => RequestCategory::AttendanceLeaves,
            self::Advance, self::EarlyPayment => RequestCategory::Financial,
            self::Complaint, self::DeductionAppeal => RequestCategory::Complaints,
            self::Certificate => RequestCategory::Documents,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Leave => 'heroicon-o-sun',
            self::Permission => 'heroicon-o-clock',
            self::Mission => 'heroicon-o-briefcase',
            self::Correction => 'heroicon-o-finger-print',
            self::Certificate => 'heroicon-o-document-text',
            self::Advance => 'heroicon-o-banknotes',
            self::EarlyPayment => 'heroicon-o-credit-card',
            self::Complaint => 'heroicon-o-chat-bubble-left-ellipsis',
            self::DeductionAppeal => 'heroicon-o-scale',
        };
    }
}
