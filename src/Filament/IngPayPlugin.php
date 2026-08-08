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
 * shows this gateway's registration, flags and currency policy, and the shared refund
 * action already appears for its orders because IngPayPaymentMethod implements
 * RefundablePaymentMethodInterface. A gateway-specific transaction-log resource would
 * go here.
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
