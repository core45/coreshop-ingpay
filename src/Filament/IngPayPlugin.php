<?php

declare(strict_types=1);

namespace Core45\IngPay\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * Registers ING Pay's admin surface into a Filament panel.
 *
 * Self-registers from the service provider via Panel::configureUsing(), so installing
 * the package needs no edit to AdminPanelProvider and `composer remove` is the whole
 * uninstall.
 *
 * The shared payment-methods overview page in core45/coreshop-payments-core already
 * shows this gateway's registration, flags and currency policy.
 *
 * The shared RefundOrderAction is attached by the host, on the Orders resource's view
 * and edit pages. It hides itself unless the order's own payment method implements
 * RefundablePaymentMethodInterface and reports that order as refundable, which
 * IngPayPaymentMethod does — so ING Pay orders get the button without this plugin
 * registering anything. An earlier version of this docblock claimed the action appeared
 * automatically; it was not wired to any resource at all until it was attached there.
 *
 * A gateway-specific transaction-log resource would go here.
 */
final class IngPayPlugin implements Plugin
{
    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'coreshop-ingpay';
    }

    public function register(Panel $panel): void
    {
        //
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
