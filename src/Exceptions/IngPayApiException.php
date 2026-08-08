<?php

declare(strict_types=1);

namespace Core45\IngPay\Exceptions;

/**
 * An ING Pay API call failed.
 *
 * Carries the gateway's own error code and message rather than collapsing every
 * failure into one opaque exception, and distinguishes permanent failures (bad token,
 * disabled payment method, validation) from transient ones worth retrying.
 */
final class IngPayApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $apiErrorCode = null,
        public readonly ?int $httpStatus = null,
    ) {
        parent::__construct($message);
    }

    /**
     * 5xx is the gateway having a bad moment; 401/406/422 will fail again identically.
     */
    public function isRetryable(): bool
    {
        return $this->httpStatus !== null && $this->httpStatus >= 500;
    }
}
