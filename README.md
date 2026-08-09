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

Rather than push a sub-method selector into the monolith's checkout —
`ProcessablePaymentMethodInterface::processPayment(Order $order)` has nowhere to carry
the choice — the package owns the route. `processPayment()` redirects to
`ingpay.select`, that page asks BLIK / bank / card, and only then is the transaction
created. BLIK is two steps because its 6-digit code must be collected first. This is how
BitBag's `InitializePaymentController` works, and it is what preserves the
zero-monolith-edit property.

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

Add the display name to `lang/<locale>.json` for every locale in
`config/laravellocalization.php` (currently `en` and `pl`). Package-internal strings
live under the `ingpay::` namespace.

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

The fuller operator guide — credential table, rollout checklist, troubleshooting — is at
`docs/INGPAY.md`.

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
