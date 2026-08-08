<?php

declare(strict_types=1);

namespace Core45\IngPay;

use Core45\IngPay\Contracts\IngPayClient;
use Core45\IngPay\Filament\IngPayPlugin;
use Core45\IngPay\Services\HttpIngPayClient;
use Core45\Payments\Enums\PaymentMethodId;
use Core45\Payments\PaymentMethodRegistry;
use Filament\Panel;
use Illuminate\Support\ServiceProvider;

final class IngPayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ingpay.php', 'ingpay');

        $this->app->bind(IngPayClient::class, HttpIngPayClient::class);

        // register(), not boot(): Filament builds its panels during
        // FilamentServiceProvider::boot(), and Laravel runs every provider's register()
        // before any boot(), so this is the only ordering guaranteed to run before the
        // panel's components are read.
        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() === config('payments-core.panel_id', 'admin')) {
                $panel->plugin(IngPayPlugin::make());
            }
        });
    }

    public function boot(): void
    {
        // extend() MUST run in boot(), not register(). The registry singleton is bound
        // by PaymentsCoreServiceProvider::register(), and Laravel loads discovered
        // providers in alphabetical order by class name — Core45\IngPay sorts BEFORE
        // Core45\Payments, so resolving the registry from register() would build a
        // throwaway instance that is replaced moments later by the real singleton, and
        // ING Pay would silently never appear at checkout.
        $this->app->make(PaymentMethodRegistry::class)->extend(
            PaymentMethodId::IngPay->value,
            IngPayPaymentMethod::class,
            [
                'active' => (bool) config('ingpay.active'),
                'show_on_frontend' => (bool) config('ingpay.show_on_frontend'),
                'pos' => false,
            ],
        );

        $this->publishes([
            __DIR__.'/../config/ingpay.php' => config_path('ingpay.php'),
        ], 'ingpay-config');

        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'ingpay');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ingpay');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
