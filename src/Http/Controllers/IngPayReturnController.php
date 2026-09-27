<?php

declare(strict_types=1);

namespace Core45\IngPay\Http\Controllers;

use Core45\Payments\Support\OrderReturnReference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Where the customer's browser lands after ING Pay is done with them.
 *
 * These routes decide nothing. The webhook is the source of truth for `paid`; a
 * customer can close the tab before being redirected, and the return URL can be
 * reached by anyone who knows it. All this does is show the right page.
 *
 * A customer whose session was lost (bank app, BLIK on another device, expired
 * cookie) still needs to land on the checkout success/failed page rather than
 * the homepage, so the return URL carries an OrderReturnReference and, when it
 * resolves to an order, the redirect forwards it.
 */
final class IngPayReturnController extends Controller
{
    public function success(Request $request): RedirectResponse
    {
        return $this->redirectTo($request, 'payments-core.routes.checkout_success', 'front.checkout.payment.success');
    }

    public function cancel(Request $request): RedirectResponse
    {
        return $this->redirectTo($request, 'payments-core.routes.checkout_failed', 'front.checkout.payment.failed');
    }

    private function redirectTo(Request $request, string $configKey, string $defaultRouteName): RedirectResponse
    {
        $routeName = (string) config($configKey, $defaultRouteName);

        $order = OrderReturnReference::resolve($request);

        if ($order !== null) {
            return redirect()->to(OrderReturnReference::localizedRoute($routeName, $order));
        }

        return redirect()->route($routeName);
    }
}
