<?php

namespace App\Exceptions;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A business rule refusal with a stable error code (spec 6.1), e.g. expired_code,
 * outside_site, insufficient_balance, deadline_passed. The message is translated
 * from lang/{locale}/api.php "errors.{code}".
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $replace  Translation placeholders
     * @param  array<string, mixed>|null  $data  Extra data returned to the app
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status = 422,
        public readonly array $replace = [],
        public readonly ?array $data = null,
    ) {
        parent::__construct($errorCode);
    }

    public function translatedMessage(): string
    {
        return __("api.errors.{$this->errorCode}", $this->replace);
    }

    public function render(): JsonResponse
    {
        return ApiResponse::error($this->errorCode, $this->translatedMessage(), $this->status, $this->data);
    }
}
