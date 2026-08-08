<?php

declare(strict_types=1);

namespace Core45\IngPay\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Where the customer's browser lands after ING Pay is done with them.
 *
 * These routes decide nothing. The webhook is the source of truth for `paid`; a
 * customer can close the tab before being redirected, and the return URL can be
 * reached by anyone who knows it. All this does is show the right page.
 */
final class IngPayReturnController extends Controller
{
    public function success(): RedirectResponse
    {
        return redirect()->route(config('payments-core.routes.checkout_success', 'front.checkout.payment.success'));
    }

    public function cancel(): RedirectResponse
    {
        return redirect()->route(config('payments-core.routes.checkout_failed', 'front.checkout.payment.failed'));
    }
}
