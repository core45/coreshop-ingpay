<?php

declare(strict_types=1);

namespace Core45\IngPay\Services;

use Illuminate\Http\Request;

/**
 * Verifies the signature on an inbound ING Pay notification.
 *
 * This is the only thing standing between a stranger's HTTP request and an order
 * being marked paid, so it is written to fail closed at every step.
 *
 * The scheme, from the documentation:
 *
 *   Header: X-Imoje-Signature: merchantid=…;serviceid=…;signature=…;alg=…
 *   Value:  hash($rawRequestBody . $shopKey, $alg)
 *
 * Note that is plain concatenation, NOT an HMAC — a detail worth stating because
 * "signature + secret" reads like HMAC and implementing it that way fails silently
 * against a live gateway.
 */
final class IngPaySignatureVerifier
{
    /**
     * The gateway names its algorithm in the request. Only these four are documented,
     * and an allowlist is what stops an attacker naming a weak or exotic one.
     *
     * @var array<string>
     */
    private const ALLOWED_ALGORITHMS = ['sha224', 'sha256', 'sha384', 'sha512'];

    /**
     * Header names to check, in order.
     *
     * The docs say X-Imoje-Signature; BitBag's plugin uses X-IngPay-Signature. Which
     * one production actually sends is unconfirmed, so both are read. Getting this
     * wrong fails silently and totally: verification fails, we answer non-200, and ING
     * retries for roughly five days before giving up.
     *
     * @var array<string>
     */
    private const HEADER_CANDIDATES = ['X-Imoje-Signature', 'X-IngPay-Signature'];

    /**
     * Verify the request, returning the header name that carried the signature.
     *
     * Returns null when verification fails for any reason. Callers must treat null as
     * "reject" and must not fall back to trusting the payload.
     */
    public function verifiedHeaderName(Request $request): ?string
    {
        $rawBody = $request->getContent();

        foreach ($this->presentHeaders($request) as $name => $value) {
            if ($this->isValid($rawBody, $value)) {
                return $name;
            }
        }

        return null;
    }

    public function verify(Request $request): bool
    {
        return $this->verifiedHeaderName($request) !== null;
    }

    /**
     * Every candidate header actually present on the request, keyed by name.
     *
     * The configured header is checked first so a shop that has pinned one gets the
     * expected name back for logging.
     *
     * @return array<string, string>
     */
    private function presentHeaders(Request $request): array
    {
        $configured = (string) config('ingpay.signature_header', 'X-Imoje-Signature');

        $names = array_values(array_unique(array_merge([$configured], self::HEADER_CANDIDATES)));

        $present = [];

        foreach ($names as $name) {
            // Symfony's header bag is case-insensitive, which is what the HTTP spec
            // requires and what a proxy may well have rewritten.
            $value = $request->headers->get($name);

            if (is_string($value) && $value !== '') {
                $present[$name] = $value;
            }
        }

        return $present;
    }

    public function isValid(string $rawBody, ?string $header): bool
    {
        if ($header === null || $header === '') {
            return false;
        }

        $parts = $this->parseHeader($header);

        $algorithm = $parts['alg'] ?? null;
        $signature = $parts['signature'] ?? null;

        if ($signature === null || !in_array($algorithm, self::ALLOWED_ALGORITHMS, true)) {
            return false;
        }

        $merchantId = (string) config('ingpay.merchant_id');
        $serviceId = (string) config('ingpay.service_id');
        $shopKey = (string) config('ingpay.shop_key');

        // An unconfigured shop must never accept a notification. Without this, an empty
        // shop key would make the expected digest trivially computable by anyone.
        if ($merchantId === '' || $serviceId === '' || $shopKey === '') {
            return false;
        }

        if (($parts['merchantid'] ?? null) !== $merchantId || ($parts['serviceid'] ?? null) !== $serviceId) {
            return false;
        }

        // Hash the RAW body. Re-encoding a decoded array changes the bytes — key order,
        // whitespace, unicode escaping — and the digest will never match.
        return hash_equals(hash($algorithm, $rawBody.$shopKey), $signature);
    }

    /**
     * Parse `merchantid=…;serviceid=…;signature=…;alg=…` into a lowercase-keyed map.
     *
     * @return array<string, string>
     */
    private function parseHeader(string $header): array
    {
        $parts = [];

        foreach (explode(';', $header) as $segment) {
            $segment = trim($segment);

            if ($segment === '' || !str_contains($segment, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $segment, 2);

            $parts[strtolower(trim($key))] = trim($value);
        }

        return $parts;
    }
}
