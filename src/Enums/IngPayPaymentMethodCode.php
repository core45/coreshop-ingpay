<?php

declare(strict_types=1);

namespace Core45\IngPay\Enums;

/**
 * The sub-methods this package offers on its own selection page.
 *
 * `POST /{merchantId}/transaction` requires BOTH `paymentMethod` and
 * `paymentMethodCode` on every create — there is no "let ING decide" value. That is
 * why the package owns a selection route instead of the host application's checkout gaining a
 * sub-method selector: `processPayment(Order $order)` keeps its one-argument signature
 * and simply redirects to `ingpay.select`.
 *
 * Which pairs a given merchant account actually has enabled is account-specific and
 * must be confirmed against a live sandbox — see the package README.
 */
enum IngPayPaymentMethodCode: string
{
    case Blik = 'blik';
    case PayByLink = 'pbl';
    case Card = 'card';
    case GooglePay = 'gpay';
    case ApplePay = 'applepay';
    case PayLater = 'imoje_paylater';

    /**
     * The `paymentMethod` value that must accompany this `paymentMethodCode`.
     */
    public function paymentMethod(): string
    {
        return match ($this) {
            self::Blik => 'blik',
            self::PayByLink => 'pbl',
            self::Card => 'card',
            self::GooglePay, self::ApplePay => 'wallet',
            self::PayLater => 'imoje_paylater',
        };
    }

    public function paymentMethodCode(): string
    {
        return match ($this) {
            self::PayByLink => 'pbl',
            default => $this->value,
        };
    }

    /**
     * BLIK needs a second step to collect the customer's 6-digit code.
     */
    public function requiresBlikCode(): bool
    {
        return $this === self::Blik;
    }

    public function label(): string
    {
        return __('ingpay::messages.method.'.$this->value);
    }

    /**
     * Cards are disabled by default on the direct API until ING has accepted the
     * merchant's PCI DSS / AoC / SAQ documentation, so a shop that has not completed
     * that paperwork should leave `card` out of its enabled list.
     *
     * @return array<self>
     */
    public static function enabled(): array
    {
        /** @var array<string> $configured */
        $configured = config('ingpay.enabled_methods', ['blik', 'pbl']);

        return array_values(array_filter(
            array_map(static fn (string $code): ?self => self::tryFrom($code), $configured),
        ));
    }
}
