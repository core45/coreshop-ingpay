<?php

declare(strict_types=1);

namespace Core45\IngPay\Contracts;

use Core45\IngPay\DTO\IngPayTransaction;
use Core45\IngPay\Exceptions\IngPayApiException;

/**
 * The ING Pay merchant API, as this package uses it.
 *
 * An interface rather than a concrete class so tests can substitute a double without
 * faking HTTP, and so a future hosted-paywall implementation could be swapped in.
 */
interface IngPayClient
{
    /**
     * Create a transaction and return the redirect target.
     *
     * @param  int  $amount  Minor units, already resolved to $currency
     * @param  string  $orderReference  The order uuid
     * @param  string  $paymentMethod  blik|pbl|ing|card|wallet|imoje_paylater|wt|imoje_installments
     * @param  string  $paymentMethodCode  blik|gpay|applepay|... or a per-bank pay-by-link code
     *
     * @throws IngPayApiException
     */
    public function createTransaction(
        int $amount,
        string $currency,
        string $orderReference,
        string $paymentMethod,
        string $paymentMethodCode,
        string $customerFirstName,
        string $customerLastName,
        string $customerEmail,
        string $successReturnUrl,
        string $failureReturnUrl,
        ?string $notificationUrl = null,
        ?string $title = null,
        ?string $locale = null,
        ?string $blikCode = null,
    ): IngPayTransaction;

    /**
     * @throws IngPayApiException
     */
    public function getTransaction(string $transactionId): IngPayTransaction;

    /**
     * @param  int  $amount  Minor units. Partial refunds are supported.
     *
     * @throws IngPayApiException
     */
    public function refund(string $transactionId, int $amount): bool;

    /**
     * Whether the gateway will currently accept a refund for this transaction.
     */
    public function canRefund(string $transactionId): bool;
}
