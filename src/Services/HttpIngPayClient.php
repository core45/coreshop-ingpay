<?php

declare(strict_types=1);

namespace Core45\IngPay\Services;

use Core45\IngPay\Contracts\IngPayClient;
use Core45\IngPay\DTO\IngPayTransaction;
use Core45\IngPay\Exceptions\IngPayApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ING Pay merchant API over HTTP.
 *
 * `merchantId` is a path segment on every endpoint; `serviceId` goes in the JSON body.
 * Authentication is a bearer token — there is no request signature. The keyed-hash
 * scheme is webhook-inbound only.
 */
final class HttpIngPayClient implements IngPayClient
{
    /**
     * Locales the customer object accepts. It is a LANGUAGE enum, not a country code,
     * so a locale outside this list must be omitted rather than guessed at.
     *
     * @var array<string>
     */
    private const SUPPORTED_LOCALES = [
        'pl', 'en', 'cs', 'de', 'es', 'fr', 'it', 'lt', 'ru', 'sk', 'sl', 'uk', 'nl', 'hu', 'ro', 'bg', 'sv',
    ];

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
    ): IngPayTransaction {
        $customer = [
            'firstName' => $customerFirstName,
            'lastName' => $customerLastName,
            'email' => $customerEmail,
        ];

        if ($locale !== null && in_array($locale, self::SUPPORTED_LOCALES, true)) {
            $customer['locale'] = $locale;
        }

        $body = [
            'type' => 'sale',
            'serviceId' => (string) config('ingpay.service_id'),
            'amount' => $amount,
            'currency' => $currency,
            'orderId' => $orderReference,
            'paymentMethod' => $paymentMethod,
            'paymentMethodCode' => $paymentMethodCode,
            'successReturnUrl' => $successReturnUrl,
            'failureReturnUrl' => $failureReturnUrl,
            'customer' => $customer,
        ];

        // Sent per transaction rather than relying on the panel's static setting, so
        // sandbox, production and a local tunnel can differ without panel edits.
        if ($notificationUrl !== null) {
            $body['notificationUrl'] = $notificationUrl;
        }

        // Optional keys are omitted rather than sent empty: the field patterns are
        // `+`-quantified and reject the empty string, so "" is a 422, not a no-op.
        if ($title !== null && $title !== '') {
            $body['title'] = mb_substr($title, 0, 255);
        }

        if ($blikCode !== null && $blikCode !== '') {
            $body['blikCode'] = $blikCode;
        }

        // Deliberately no `billing` or `shipping`. Their street/city/region patterns are
        // ^[A-Za-z0-9 ]+$ — no dots, hyphens, slashes or diacritics — so a normal Polish
        // address ("ul. Kwiatowa 12/3", "Łódź") is a guaranteed 422.

        $response = $this->request()->post($this->url('transaction'), $body);

        return IngPayTransaction::fromResponse($this->decode($response, 'createTransaction'));
    }

    public function getTransaction(string $transactionId): IngPayTransaction
    {
        $response = $this->request()->get($this->url('transaction/'.$transactionId));

        return IngPayTransaction::fromResponse($this->decode($response, 'getTransaction'));
    }

    public function refund(string $transactionId, int $amount): bool
    {
        $response = $this->request()->post($this->url('transaction/'.$transactionId.'/refund'), [
            'type' => 'refund',
            'serviceId' => (string) config('ingpay.service_id'),
            'amount' => $amount,
        ]);

        $this->decode($response, 'refund');

        return true;
    }

    public function canRefund(string $transactionId): bool
    {
        $response = $this->request()->post($this->url('transaction/'.$transactionId.'/can-refund'), [
            'serviceId' => (string) config('ingpay.service_id'),
        ]);

        return $response->successful();
    }

    private function request(): PendingRequest
    {
        return Http::withToken((string) config('ingpay.api_token'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('ingpay.timeout', 10));
    }

    private function url(string $path): string
    {
        $base = config('ingpay.api_url')
            ?: (config('ingpay.sandbox')
                ? config('ingpay.sandbox_api_url')
                : config('ingpay.production_api_url'));

        return rtrim((string) $base, '/').'/'.(string) config('ingpay.merchant_id').'/'.$path;
    }

    /**
     * Turn a response into an array, or throw with the gateway's own error detail.
     *
     * BitBag's client never checks the status code and collapses every failure into one
     * generic exception. Doing that here would make a disabled payment method and an
     * expired token indistinguishable in the logs.
     *
     * @return array<string, mixed>
     */
    private function decode(Response $response, string $context): array
    {
        if ($response->successful()) {
            /** @var array<string, mixed> $data */
            $data = $response->json() ?? [];

            return $data;
        }

        /** @var array<string, mixed> $error */
        $error = $response->json('apiErrorResponse') ?? [];

        $code = isset($error['code']) ? (string) $error['code'] : null;
        $message = isset($error['message']) ? (string) $error['message'] : $response->reason();

        // Never log api_token or shop_key. The request body carries neither — the token
        // lives in the Authorization header and the shop key is webhook-only — so
        // logging the status and the gateway's message is safe.
        Log::error('IngPay API error', [
            'context' => $context,
            'status' => $response->status(),
            'code' => $code,
            'message' => $message,
        ]);

        throw new IngPayApiException(
            'IngPay '.$context.' failed: '.$message,
            apiErrorCode: $code,
            httpStatus: $response->status(),
        );
    }
}
