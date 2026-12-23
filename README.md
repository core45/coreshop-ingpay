# core45/coreshop-ingpay

ING Pay (ING Bank Śląski) for Coreshop — payment method **ID 12**.

The gateway was called **imoje** until ING renamed it on 2026-07-01. Most material
online, including BitBag's Sylius plugin history, still uses the old name, and
`api.imoje.pl` still resolves to the same backend. This package targets the current
names.

Built natively against `core45/coreshop-payments-core`, and installed with **no edit to
the host application** — no route file, no `AdminPanelProvider` entry, no checkout
change. `composer require` and six `.env` variables are the whole installation.

## The API

| Item | Value |
|---|---|
| Production | `https://api.pay.ing.pl/v1/merchant` |
| Sandbox | `https://api.sandbox.pay.ing.pl/v1/merchant` |
| Credentials | Panel (`https://pay.ing.pl`) → *Shops* → your shop → *Details* → *Data for integration*: Merchant ID, Shop ID (= `serviceId`), Shop key, Authorisation token |
| Auth | `Authorization: Bearer <token>`. `merchantId` is a path segment, `serviceId` goes in the body |
| Amount | Integer, smallest currency unit |
| Currencies | PLN EUR USD GBP CHF SEK HUF CZK BGN RON |
| Statuses | `new`, `pending`, `authorized`, `settled`, `rejected`, `cancelled`, `error` — all lowercase |

**`settled` is the paid state.** There is no `success`, `failed` or `refunded`
transaction status; refunds are a separate resource.

## Why this package owns a selection page

`POST /{merchantId}/transaction` requires **both** `paymentMethod` and
`paymentMethodCode` on every create. There is no "let the customer choose on ING's page"
value, so "select ING Pay → redirect → pick your bank there" is simply not what the
direct API does.

Rather than push a sub-method selector into the host application's checkout —
`ProcessablePaymentMethodInterface::processPayment(Order $order)` has nowhere to carry
the choice — the package owns the route. `processPayment()` redirects to
`ingpay.select`, that page asks BLIK / bank / card, and only then is the transaction
created. BLIK is two steps because its 6-digit code must be collected first. This is how
BitBag's `InitializePaymentController` works, and it is what preserves the
zero-host-edit property.

## Webhook

Single endpoint, signature-authenticated:

- Signature is `hash($rawBody . $shopKey, $alg)` — **plain concatenation, not HMAC**.
  Implementing it as an HMAC fails silently against the live gateway.
- The algorithm name arrives in the request, so it is allowlisted
  (`sha224|sha256|sha384|sha512`) rather than passed to `hash()`.
- Header name is **unconfirmed**: the docs say `X-Imoje-Signature`, BitBag uses
  `X-IngPay-Signature`. Both are read and the one that arrived is logged.
- Order status changes only after verification succeeds.
- Everything that is not a signature failure is acknowledged `200 {"status":"ok"}`.
  ING retries a non-200 on a 3×10s → 5×5min → 5×60min → 5×360min → 5×720min schedule —
  roughly five days — so a 500 on a notification we merely do not recognise buys days of
  pointless traffic. `204` is not acceptable: it has no body.
- Replays are a no-op because `MarkOrderAsPaid` returns false for an already-paid order.

Optional defence in depth: ING publishes its notification source IPs —
`5.196.116.32/28`, `51.195.95.0/28`, `54.37.185.64/28`, `54.37.185.80/28`,
`147.135.151.16/28` (ports 80/443). The signature is the authoritative control.

## Traps designed around

1. **Never send `billing` or `shipping`.** Their `street`, `city` and `region` patterns
   are `^[A-Za-z0-9 ]+$` — no dots, hyphens, slashes or diacritics — so a normal Polish
   address (`ul. Kwiatowa 12/3`, `Łódź`) is a guaranteed 422. Names are fine.
2. **Omit optional keys rather than sending `""`.** The patterns are `+`-quantified and
   reject the empty string, so an empty `phone` is a 422, not a no-op.
3. **`locale` is a language enum, not a country code.** Derived from the app locale and
   omitted when it is not in ING's list.
4. **The redirect URL's location is unconfirmed.** The spec nests it at
   `transaction.action.url`; BitBag reads top-level `action.url`. Both are read.
5. **Amount currency.** `orders.total` is minor units in the shop's *base* currency, so
   `total_in_currency` is used when the order is denominated differently. Sending
   `total` under a foreign currency code would charge the wrong number.

## Installation

```bash
composer require core45/coreshop-ingpay
php artisan vendor:publish --tag=ingpay-config   # only to override defaults
php artisan shield:generate                      # permissions for the package's resources
php artisan filament:optimize-clear              # if this environment caches panel components
```

```dotenv
INGPAY_ENABLED=false
INGPAY_SANDBOX=true
INGPAY_MERCHANT_ID=
INGPAY_SERVICE_ID=
INGPAY_SHOP_KEY=
INGPAY_API_TOKEN=
```

Three more exist with working defaults, so they only need setting to override:

```dotenv
INGPAY_API_URL=          # null default: resolved from INGPAY_SANDBOX. Set only to point at something else, e.g. a local mock
INGPAY_SIGNATURE_HEADER=X-Imoje-Signature   # does not replace the two hardcoded candidate headers — see below
INGPAY_TIMEOUT=10        # seconds, passed straight to the HTTP client's ->timeout()
```

`INGPAY_SIGNATURE_HEADER` does **not** decide which header the webhook accepts:
`X-Imoje-Signature` and `X-IngPay-Signature` are always both checked regardless of this
setting. It only adds a third header name to check first — useful if a proxy or gateway
renames the header to something outside those two.

The package ships its strings (display name, selection page, errors) under the `ingpay::`
namespace for `en` and `pl` (`resources/lang/`). For any other locale the host
application adds its own translations, for example `lang/vendor/ingpay/<locale>/messages.php`.

## Merchant panel setup

Configure this webhook URL in the ING Pay panel:

```
https://<your-domain>/payment/ingpay/webhook
```

That's `POST payment/ingpay/webhook` (route name `ingpay.webhook`), registered
unconditionally in `routes/web.php` regardless of `ingpay.enabled` — confirmed to match
the `ingpay.webhook_path` config default.

## Verifying the install

```bash
php artisan route:list --path=ingpay
```

Should list `ingpay.webhook`, `ingpay.select`, `ingpay.select.submit`,
`ingpay.return.success` and `ingpay.return.cancel`.

## Credentials

All four come from one place in the merchant panel: *Shops* → your shop → *Details* →
*Data for integration*.

| Panel label | `.env` variable |
|---|---|
| Merchant ID | `INGPAY_MERCHANT_ID` |
| Shop ID | `INGPAY_SERVICE_ID` |
| Shop key | `INGPAY_SHOP_KEY` |
| Authorisation token | `INGPAY_API_TOKEN` |

Sandbox and production credentials are requested **separately** from ING and both have
lead time; ask for them before they are needed. `INGPAY_SANDBOX` selects the sandbox or
production host; it does not switch credentials, so change both together.

## Configuration

`config/ingpay.php` (override with `--tag=ingpay-config`):

| Key | Default | Meaning |
|---|---|---|
| `enabled`, `active`, `show_on_frontend` | `INGPAY_ENABLED` (false) | One variable switches the gateway on and off. A host entry in `config/payment-methods.php` still overrides per key |
| `sandbox` | `INGPAY_SANDBOX` (true) | Chooses `sandbox_api_url` or `production_api_url` |
| `supported_currencies` | the shop's base currency only | Widen deliberately; ING accepts PLN EUR USD GBP CHF SEK HUF CZK BGN RON |
| `enabled_methods` | `blik`, `pbl` | Sub-methods offered on the selection page. Valid: `blik`, `pbl`, `card`, `gpay`, `applepay`, `imoje_paylater` |
| `webhook_path` | `payment/ingpay/webhook` | Must match `routes/web.php` |
| `timeout` | `INGPAY_TIMEOUT` (10 s) | HTTP client timeout |

## How a payment flows

1. The customer picks ING Pay at checkout; `processPayment()` redirects to
   `/payment/ingpay/select/{order uuid}` with the signed reference of the order (`order` and
   `order_signature`, from `OrderReturnReference` in `coreshop-payments-core`). The page
   and its form need that reference; without it they answer as for a missing order. Build
   links to them with `Core45\IngPay\Support\PaymentPageLink::to('ingpay.select', $order)`,
   not with `route()` alone.
2. The customer picks BLIK / bank / card (BLIK then asks for its 6-digit code). Only
   unpaid orders can be paid here: a missing, paid, cancelled or refunded order, or one
   whose loyalty points were already given back, is sent to the checkout failure page.
3. The transaction is created (`orderId` is the order's `uuid`; the gateway transaction
   id is stored in `payment_gateway_order_id`, the gateway name as `ingpay`) and the
   customer is redirected to ING Pay. If the order was paid while the transaction was being
   created, the stored id stays and the customer is sent to the checkout success page.
4. ING Pay calls the webhook. `settled` marks the order paid through the shared
   `MarkOrderAsPaid` action; any other status is logged and acknowledged. That includes
   `rejected`, `cancelled` and `error`: they end one transaction, not the order. The order
   keeps its stock reservation, and the customer can pay it again on the selection page.
   No `PaymentFailed` event is sent. What an order holds is given back by the host when the
   order stays unpaid (see Host duties). A `settled` notice for an order that is already
   paid changes nothing. If it names another transaction than the recorded one, the log gets
   the critical entry `IngPay webhook: second payment for an already-paid order, check it in
   the ING Pay panel` with both transaction ids. Staff must watch it: the customer may have
   paid twice.
5. The customer returns to `/payment/ingpay/success` or `/payment/ingpay/cancel`, which
   redirect to the checkout success or failure page (route names from
   `payments-core.routes.checkout_success` / `checkout_failed`). The return URL carries an
   order reference so a customer who lost their session still lands correctly.

**The webhook is the source of truth for `paid`, not the return URL.** A customer can
close the tab, and the return URL can be visited by anyone who knows it.

A failed signature answers `401`; a notification without a `transaction` object (for
example an expired payment link) or for an unknown order is acknowledged `200`.

## Refunds

`IngPayPaymentMethod` implements `RefundablePaymentMethodInterface`: full and partial
refunds, amounts in the smallest currency unit. `canRefund()` asks the gateway whether
the transaction is refundable before the shared refund action offers itself. The action
is attached by the host to its Orders resource (see Host duties).

## Host duties

The package needs these from the host application:

- `core45/coreshop-payments-core` and an Order model (`payments-core.order_model`) with
  `uuid`, `paid`, `status_id`, `total`, `total_in_currency`, `currency_code`,
  `first_name`, `family_name`, `contact_email`, `payment_gateway_name` and
  `payment_gateway_order_id`.
- Scheduled jobs that release what an unpaid order holds: its stock reservation and, where
  the shop has them, spent loyalty points and reserved gift vouchers. This package never
  releases them after a failed payment.
- Checkout success and failure routes (default names `front.checkout.payment.success` and
  `front.checkout.payment.failed`, or set `payments-core.routes.*`).
- The shared refund action attached to the Orders resource, if refunds from the panel are
  wanted.
- Translations for locales other than `en` and `pl`.

## Production rollout

1. Request production credentials (separate from sandbox).
2. Configure the production webhook URL in the panel.
3. Deploy with `INGPAY_ENABLED=false` and confirm nothing changed.
4. Flip to `true`, then rebuild caches (`config:clear && config:cache`, and
   `filament:optimize-clear && filament:optimize` where used). Routes register
   unconditionally, but the `active` flag comes from config and admin resources come from
   the panel component cache; flipping without a rebuild leaves the gateway half-wired.
5. `php artisan route:list --path=ingpay` should show the webhook, and the method should
   appear at checkout.
6. One real low-value transaction, then a refund test.
7. Watch the logs for the first week: `IngPay webhook`, `IngPay API error`,
   `PAYMENT ERROR`.

## Troubleshooting

- **Payments start but never confirm.** The webhook is not arriving or not verifying.
  Check `route:list --path=ingpay` shows it (a route cache built before the package was
  installed will not), then look for `IngPay webhook: signature verification failed` in
  the logs. The signature is `hash(rawBody . shopKey, alg)`, **not** an HMAC.
- **Nothing in the logs at all.** Check whether a firewall, bot-blocking middleware or WAF
  on the host bans the gateway's source IP.
- **406 from the gateway.** That payment method or channel is disabled on the account,
  most often cards before the PCI paperwork has cleared.
- **422 from the gateway.** Usually an address or an empty optional field. The package
  never sends `billing`/`shipping` for exactly this reason.

## Privacy

Sent to ING Pay: order amount and currency, the order's `uuid` and a title, the
customer's first name, last name and email, the interface language, the return and
notification URLs, and the BLIK code the customer typed. No postal address or phone is
sent. Webhook logs never contain the raw body or credentials; a rejected signature logs
the caller's IP.

References: API docs <https://bump.sh/pgw/doc/imoje-api-en>, merchant panel
<https://pay.ing.pl>. API knowledge (not code) reused from BitBagCommerce/SyliusIngPayPlugin (MIT).

## Cards need paperwork first

Card payments through the direct API are **disabled by default** by ING until the
merchant's PCI DSS / AoC / SAQ documentation has been accepted. `card` is therefore
absent from `ingpay.enabled_methods` by default — offering it earlier produces a 406.
BLIK and pay-by-link are unaffected.

## Still unverified

These need a live sandbox and are **not** covered by the test suite, which uses
synthetic fixtures:

- Which signature header the gateway actually sends.
- Where the redirect URL sits in a real create-transaction response.
- Which `paymentMethod` / `paymentMethodCode` pairs this merchant account has enabled.
- Whether BLIK accepts its 6-digit code on the create call or needs the documented
  second step.

## License

BSD-2-Clause. See `LICENSE`.
