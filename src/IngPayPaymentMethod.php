<?php

declare(strict_types=1);

namespace Core45\IngPay;

use App\Models\Order;
use Core45\IngPay\Support\PaymentPageLink;
use Core45\Payments\AbstractPaymentMethod;
use Core45\Payments\Contracts\ProcessablePaymentMethodInterface;
use Core45\Payments\Contracts\RefundablePaymentMethodInterface;
use Core45\Payments\Enums\PaymentMethodId;
use Illuminate\Http\RedirectResponse;

/**
 * ING Pay (ING Bank Śląski), payment method ID 12.
 *
 * The gateway was called imoje until ING renamed it on 2026-07-01. The old
 * api.imoje.pl host still resolves to the same backend, but this package targets the
 * current names.
 */
final class IngPayPaymentMethod extends AbstractPaymentMethod implements ProcessablePaymentMethodInterface, RefundablePaymentMethodInterface
{
    public function __construct(private readonly Contracts\IngPayClient $client) {}

    public function getId(): int
    {
        return PaymentMethodId::IngPay->value;
    }

    public function getName(): string
    {
        return __('ingpay::messages.name');
    }

    public function getRemarks(): string
    {
        return __('ingpay::messages.remarks');
    }

    public function isOnline(): bool
    {
        return true;
    }

    public function requiresExternalRedirect(): bool
    {
        return true;
    }

    /**
     * @return array<string>
     */
    public function getSupportedCurrencies(): array
    {
        /** @var array<string> $currencies */
        $currencies = config('ingpay.supported_currencies', [config('money.defaultCurrency', 'PLN')]);

        return $currencies;
    }

    /**
     * Hand the customer to this package's own sub-method selection page.
     *
     * The transaction is NOT created here. The direct transaction API requires
     * `paymentMethod` and `paymentMethodCode` on every create, and there is nowhere in
     * this one-argument signature to carry the customer's choice — so the package owns
     * a route that asks (and, for BLIK, collects the 6-digit code) and creates the
     * transaction afterwards. The host application's checkout is untouched.
     */
    public function processPayment(Order $order): RedirectResponse
    {
        $this->storeOrderSessionId($order);

        return new RedirectResponse(PaymentPageLink::to('ingpay.select', $order));
    }

    /**
     * The amount to charge, in the smallest unit of the order's own currency.
     *
     * `orders.total` is an unsignedInteger in the shop's BASE currency, in minor units
     * (Order::getCurrTotalAttribute() divides by 100). When the order is denominated in
     * a different currency the charged amount lives in `total_in_currency`. Sending
     * `total` under a foreign currency code would charge the wrong number — a latent
     * bug that today's base-currency-only gate hides, and that widening
     * `supported_currencies` would expose.
     */
    public function chargeableAmount(Order $order): int
    {
        $base = config('money.defaultCurrency');

        if ($order->currency_code && $order->currency_code !== $base && $order->total_in_currency) {
            return (int) $order->total_in_currency;
        }

        return (int) $order->total;
    }

    public function refund(Order $order, int $amount): bool
    {
        if (!$order->payment_gateway_order_id) {
            return false;
        }

        return $this->client->refund((string) $order->payment_gateway_order_id, $amount);
    }

    public function canRefund(Order $order): bool
    {
        if (!$order->paid || !$order->payment_gateway_order_id) {
            return false;
        }

        return $this->client->canRefund((string) $order->payment_gateway_order_id);
    }
}
