<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| ING Pay
|--------------------------------------------------------------------------
|
| All four credentials come from one place in the merchant panel
| (https://pay.ing.pl): Shops -> select shop -> Details -> Data for integration.
| They are Merchant ID, Shop ID (= serviceId), Shop key and Authorisation token.
|
*/

return [

    'enabled' => env('INGPAY_ENABLED', false),

    // The registry flags. Both follow `enabled` so one variable switches the gateway
    // on and off; a host entry in config/payment-methods.php still overrides per key.
    'active' => env('INGPAY_ENABLED', false),
    'show_on_frontend' => env('INGPAY_ENABLED', false),

    'sandbox' => env('INGPAY_SANDBOX', true),

    // Null resolves from the sandbox flag. Set it explicitly only to point at
    // something else, such as a local mock.
    'api_url' => env('INGPAY_API_URL'),

    'production_api_url' => 'https://api.pay.ing.pl/v1/merchant',
    'sandbox_api_url' => 'https://api.sandbox.pay.ing.pl/v1/merchant',

    'merchant_id' => env('INGPAY_MERCHANT_ID'),
    'service_id' => env('INGPAY_SERVICE_ID'),
    'shop_key' => env('INGPAY_SHOP_KEY'),
    'api_token' => env('INGPAY_API_TOKEN'),

    /*
    | ING Pay supports PLN EUR USD GBP CHF SEK HUF CZK BGN RON.
    |
    | Defaulting to the shop's base currency only is deliberate. Widening this is
    | safe as far as the amount goes — HttpIngPayClient is sent an already-resolved
    | minor-unit amount by IngPayPaymentMethod::chargeableAmount(), which picks
    | total_in_currency for a foreign-currency order — but it should still be a
    | conscious decision per shop.
    */
    'supported_currencies' => [config('money.defaultCurrency', 'PLN')],

    /*
    | The sub-methods offered on this package's selection page.
    |
    | 'card' is deliberately absent by default: card payments through the direct API
    | stay disabled by ING until the merchant's PCI DSS / AoC / SAQ documentation has
    | been accepted, so offering the option before then produces a 406 at the gateway.
    |
    | Which pairs a given merchant account actually has enabled is account-specific
    | and must be confirmed against a live sandbox.
    |
    | Valid values: blik, pbl, card, gpay, applepay, imoje_paylater
    */
    'enabled_methods' => ['blik', 'pbl'],

    /*
    | Must match the URI in the package's routes/web.php.
    |
    | No `api/` prefix is needed: the webhook route is bare-loaded, so it carries no
    | middleware group and therefore never reaches CSRF validation at all.
    */
    'webhook_path' => 'payment/ingpay/webhook',

    /*
    | The documentation says X-Imoje-Signature; BitBag's Sylius plugin uses
    | X-IngPay-Signature. Both are read, whatever this is set to, and the one that
    | actually arrived is logged — a missing header is a silent, total failure
    | (verification fails, non-200, ING retries for days, then gives up).
    */
    'signature_header' => env('INGPAY_SIGNATURE_HEADER', 'X-Imoje-Signature'),

    'timeout' => env('INGPAY_TIMEOUT', 10),

];
