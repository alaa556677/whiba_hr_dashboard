<?php

namespace App\Http\Requests\Api\Requests;

use App\Enums\RequestType;
use App\Http\Requests\Api\ApiFormRequest;
use Illuminate\Http\UploadedFile;

/**
 * POST /requests: "type" + the payload fields of that type. One subclass per type.
 */
abstract class StoreEmployeeRequest extends ApiFormRequest
{
    abstract public function requestType(): RequestType;

    /**
     * @return array<string, mixed>
     */
    abstract protected function payloadRules(): array;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'type' => ['required', 'in:'.$this->requestType()->value],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,heic,webp', 'max:10240'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,heic,webp', 'max:10240'],
        ], $this->payloadRules());
    }

    /**
     * Only the payload fields of this type.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return collect($this->validated())
            ->only(array_keys($this->payloadRules()))
            ->all();
    }

    /**
     * @return list<UploadedFile>
     */
    public function uploadedFiles(): array
    {
        return array_values(array_filter([$this->file('attachment'), ...(array) $this->file('attachments', [])]));
    }

    public static function forType(RequestType $type): string
    {
        return match ($type) {
            RequestType::Leave => StoreLeaveRequest::class,
            RequestType::Permission => StorePermissionRequest::class,
            RequestType::Mission => StoreMissionRequest::class,
            RequestType::Correction => StoreCorrectionRequest::class,
            RequestType::Certificate => StoreCertificateRequest::class,
            RequestType::Advance => StoreAdvanceRequest::class,
            RequestType::EarlyPayment => StoreEarlyPaymentRequest::class,
            RequestType::Complaint => StoreComplaintRequest::class,
            RequestType::DeductionAppeal => StoreDeductionAppealRequest::class,
        };
    }
}
