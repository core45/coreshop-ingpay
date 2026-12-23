<?php

declare(strict_types=1);

namespace Core45\IngPay\Http\Controllers;

use App\Models\Order;
use Core45\IngPay\Enums\IngPayStatus;
use Core45\IngPay\Services\IngPaySignatureVerifier;
use Core45\Payments\Actions\MarkOrderAsPaid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * The single ING Pay notification endpoint.
 *
 * Two rules govern every branch here:
 *
 * 1. The order's status may change ONLY after signature verification succeeds.
 * 2. Anything that is not a signature failure must be acknowledged with 200 and the
 *    exact body {"status":"ok"}. ING retries a non-200 on a 3x10s, 5x5min, 5x60min,
 *    5x360min, 5x720min schedule — roughly five days — so answering 500 to a
 *    notification we simply do not recognise generates days of pointless traffic.
 */
final class IngPayWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        IngPaySignatureVerifier $verifier,
        MarkOrderAsPaid $markOrderAsPaid,
    ): JsonResponse {
        $headerName = $verifier->verifiedHeaderName($request);

        if ($headerName === null) {
            // Never log the raw body or any credential here.
            Log::warning('IngPay webhook: signature verification failed', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['status' => 'invalid signature'], 401);
        }

        // Which header name production actually uses is unconfirmed (the docs and
        // BitBag's plugin disagree), so record the one that arrived.
        Log::info('IngPay webhook: signature verified', ['header' => $headerName]);

        $payload = $request->json()->all();

        $transaction = $payload['transaction'] ?? null;

        if (!is_array($transaction)) {
            // The docs state a `payment` object may arrive with no `transaction` at all,
            // when a payment link expires or is cancelled. BitBag's plugin throws here,
            // which starts the whole retry cycle for a non-event.
            Log::info('IngPay webhook: notification carried no transaction, acknowledged', [
                'keys' => array_keys($payload),
            ]);

            return $this->ack();
        }

        $order = $this->resolveOrder($transaction);

        if (!$order) {
            Log::warning('IngPay webhook: no matching order', [
                'transaction_id' => $transaction['id'] ?? null,
                'order_reference' => $transaction['orderId'] ?? null,
            ]);

            return $this->ack();
        }

        $statusValue = (string) ($transaction['status'] ?? '');
        // tryFrom, not from: an unrecognised status must not become a 500 and therefore
        // days of retries.
        $status = IngPayStatus::tryFrom($statusValue);

        match (true) {
            $status?->isPaid() === true => $this->confirm($markOrderAsPaid, $order, $transaction),
            $status?->isFailure() === true => $this->logFailedAttempt($order, $transaction, $statusValue),
            default => Log::info('IngPay webhook: status ignored', [
                'order' => $order->uuid,
                'status' => $statusValue,
            ]),
        };

        return $this->ack();
    }

    /**
     * @param  array<string, mixed>  $transaction
     */
    private function confirm(MarkOrderAsPaid $markOrderAsPaid, Order $order, array $transaction): void
    {
        // Idempotency is the action's job: it returns false for an already-paid order,
        // so a duplicate delivery is a no-op rather than a second stock deduction. The
        // endpoint still answers 200 either way.
        $confirmed = $markOrderAsPaid->handle($order, 'ingpay', [
            'payment_gateway_order_id' => $transaction['id'] ?? null,
            'payment_gateway_method_id' => $transaction['paymentMethod'] ?? null,
            'payment_gateway_statement' => $transaction['paymentMethodCode'] ?? null,
        ]);

        if (!$confirmed) {
            $this->logAlreadyPaid($order, $transaction);
        }
    }

    /**
     * The transaction that paid the order is a replayed delivery; another one is a second
     * payment that somebody has to refund.
     *
     * @param  array<string, mixed>  $transaction
     */
    private function logAlreadyPaid(Order $order, array $transaction): void
    {
        // Read again: the order may have been paid after this request read it.
        $paidTransactionId = $order->fresh()?->payment_gateway_order_id;
        $transactionId = $transaction['id'] ?? null;

        if ($paidTransactionId === $transactionId) {
            Log::info('IngPay webhook: duplicate delivery for an already-paid order', [
                'order' => $order->uuid,
            ]);

            return;
        }

        Log::critical('IngPay webhook: second payment for an already-paid order, check it in the ING Pay panel', [
            'order' => $order->uuid,
            'paid_transaction_id' => $paidTransactionId,
            'new_transaction_id' => $transactionId,
        ]);
    }

    /**
     * No PaymentFailed: it gives back the stock and everything else held for the order, but the
     * notice is about one transaction. The customer can pay the order again on the selection page,
     * or already has another transaction open, and that payment would then be late. An order that is
     * never paid gives back what it holds when its reservation expires.
     *
     * @param  array<string, mixed>  $transaction
     */
    private function logFailedAttempt(Order $order, array $transaction, string $statusValue): void
    {
        Log::info('IngPay webhook: payment attempt failed', [
            'order' => $order->uuid,
            'transaction_id' => $transaction['id'] ?? null,
            'status' => $statusValue,
        ]);
    }

    /**
     * @param  array<string, mixed>  $transaction
     */
    private function resolveOrder(array $transaction): ?Order
    {
        /** @var class-string<Order> $model */
        $model = config('payments-core.order_model', Order::class);

        $transactionId = isset($transaction['id']) ? (string) $transaction['id'] : null;
        $reference = isset($transaction['orderId']) ? (string) $transaction['orderId'] : null;

        // uuid is the stable identifier we send as orderId, so it is tried first;
        // payment_gateway_order_id only exists once the transaction has been created.
        if ($reference !== null && $reference !== '') {
            $order = $model::query()->where('uuid', $reference)->first();

            if ($order) {
                return $order;
            }
        }

        if ($transactionId !== null && $transactionId !== '') {
            return $model::query()->where('payment_gateway_order_id', $transactionId)->first();
        }

        return null;
    }

    /**
     * ING Pay requires 200 with this exact body. Anything else — including a 204,
     * which carries no body — triggers the retry schedule.
     */
    private function ack(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }
}
