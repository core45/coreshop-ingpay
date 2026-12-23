<?php

declare(strict_types=1);

namespace Core45\IngPay\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use Core45\IngPay\Contracts\IngPayClient;
use Core45\IngPay\Enums\IngPayPaymentMethodCode;
use Core45\IngPay\Exceptions\IngPayApiException;
use Core45\IngPay\IngPayPaymentMethod;
use Core45\IngPay\Support\PaymentPageLink;
use Core45\Payments\Support\OrderReturnReference;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The sub-method chooser this package owns.
 *
 * `POST /{merchantId}/transaction` requires both `paymentMethod` and
 * `paymentMethodCode`, and there is no "let ING decide" value — so somebody has to ask
 * the customer. Asking here rather than in the host application's checkout is what keeps this
 * gateway a zero-host-edit install: `processPayment()` keeps its one-argument
 * signature and just redirects to `ingpay.select`.
 *
 * BLIK is a two-step flow because its 6-digit code has to be collected before the
 * transaction is created.
 */
final class IngPaySelectController extends Controller
{
    public function show(Request $request, string $order): View|RedirectResponse
    {
        $model = $this->findOrder($request, $order);

        if (!$model) {
            return redirect()->route('front.checkout.payment.failed');
        }

        $selected = IngPayPaymentMethodCode::tryFrom((string) $request->query('method', ''));

        return view('ingpay::select', [
            'order' => $model,
            'submitUrl' => PaymentPageLink::to('ingpay.select.submit', $model),
            'methods' => IngPayPaymentMethodCode::enabled(),
            'selected' => $selected,
            // Step two: BLIK asks for the code on the same page once it is chosen.
            'needsBlikCode' => $selected?->requiresBlikCode() ?? false,
        ]);
    }

    public function submit(Request $request, string $order, IngPayClient $client): RedirectResponse
    {
        $model = $this->findOrder($request, $order);

        if (!$model) {
            return redirect()->route('front.checkout.payment.failed');
        }

        $validated = $request->validate([
            'method' => 'required|string',
            'blik_code' => 'nullable|digits:6',
        ]);

        $method = IngPayPaymentMethodCode::tryFrom($validated['method']);

        if ($method === null || !in_array($method, IngPayPaymentMethodCode::enabled(), true)) {
            return back()->withErrors(['method' => __('ingpay::messages.select.invalid_method')]);
        }

        // Send the customer back for the code rather than creating a transaction that
        // cannot complete.
        if ($method->requiresBlikCode() && empty($validated['blik_code'])) {
            return redirect()->to(PaymentPageLink::to('ingpay.select', $model, ['method' => $method->value]));
        }

        /** @var IngPayPaymentMethod $paymentMethod */
        $paymentMethod = app(IngPayPaymentMethod::class);

        try {
            $transaction = $client->createTransaction(
                amount: $paymentMethod->chargeableAmount($model),
                currency: (string) ($model->currency_code ?: config('money.defaultCurrency', 'PLN')),
                // uuid, not session_id: it is the stable identifier the webhook resolves
                // against, and what the webhook looks the order up by.
                orderReference: (string) $model->uuid,
                paymentMethod: $method->paymentMethod(),
                paymentMethodCode: $method->paymentMethodCode(),
                customerFirstName: (string) $model->first_name,
                customerLastName: (string) $model->family_name,
                customerEmail: (string) $model->contact_email,
                successReturnUrl: OrderReturnReference::appendTo(route('ingpay.return.success'), $model),
                failureReturnUrl: OrderReturnReference::appendTo(route('ingpay.return.cancel'), $model),
                notificationUrl: route('ingpay.webhook'),
                title: __('ingpay::messages.transaction_title', ['order' => $model->uuid]),
                locale: app()->getLocale(),
                blikCode: $validated['blik_code'] ?? null,
            );
        } catch (IngPayApiException $e) {
            Log::error('IngPay: could not create transaction', [
                'order' => $model->uuid,
                'code' => $e->apiErrorCode,
                'retryable' => $e->isRetryable(),
            ]);

            return back()->withErrors(['method' => __('ingpay::messages.select.gateway_error')]);
        }

        if ($transaction->redirectUrl === null) {
            Log::error('IngPay: transaction created without a redirect URL', [
                'order' => $model->uuid,
                'transaction' => $transaction->id,
            ]);

            return back()->withErrors(['method' => __('ingpay::messages.select.gateway_error')]);
        }

        if (!$this->storeTransactionId($model, $transaction->id)) {
            return redirect()->to(OrderReturnReference::localizedRoute(
                (string) config('payments-core.routes.checkout_success', 'front.checkout.payment.success'),
                $model,
            ));
        }

        return redirect()->away($transaction->redirectUrl);
    }

    /**
     * Stores the id of the new transaction, unless the order was paid while ING Pay was asked:
     * then the stored id belongs to that payment, a refund needs it, and the customer must not
     * pay again.
     */
    private function storeTransactionId(Order $order, string $transactionId): bool
    {
        return DB::transaction(function () use ($order, $transactionId): bool {
            if ($order->newQuery()->whereKey($order->getKey())->lockForUpdate()->value('paid')) {
                return false;
            }

            // save(), not saveQuietly(): MarkOrderAsPaid uses save() on the confirmation
            // path, so observers fire there; making the initiation path quiet would be an
            // unexplained inconsistency.
            $order->payment_gateway_name = 'ingpay';
            $order->payment_gateway_order_id = $transactionId;
            $order->save();

            return true;
        });
    }

    /**
     * An unpaid order that may still take money. Refused exactly like a missing order:
     *
     * - a request without the signed reference of the order;
     * - a CANCELLED or REFUNDED order, which is not going to be fulfilled;
     * - an order whose loyalty points were already given back (the stale-unpaid return). The
     *   customer may have spent them since, so paying now would make respend() drive the balance
     *   negative and ship both orders.
     *
     * status_id is nullable and SQL `NOT IN` drops NULL rows, hence the explicit whereNull().
     */
    private function findOrder(Request $request, string $uuid): ?Order
    {
        if (!PaymentPageLink::isValid($request, $uuid)) {
            return null;
        }

        /** @var class-string<Order> $model */
        $model = config('payments-core.order_model', Order::class);

        return $model::query()
            ->where('uuid', $uuid)
            ->where('paid', false)
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('status_id')
                ->orWhereNotIn('status_id', [OrderStatus::CANCELLED->value, OrderStatus::REFUNDED->value]))
            ->where(fn (Builder $query): Builder => $query
                ->where('loyalty_points_spent', '<=', 0)
                ->orWhereNull('loyalty_points_returned_at'))
            ->first();
    }
}
