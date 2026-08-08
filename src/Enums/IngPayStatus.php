<?php

declare(strict_types=1);

namespace Core45\IngPay\Enums;

/**
 * ING Pay transaction statuses, exactly as documented — all lowercase.
 *
 * `settled` is the paid state. There is no `success`, `failed` or `refunded`
 * transaction status; refunds are a separate resource.
 */
enum IngPayStatus: string
{
    case New = 'new';
    case Pending = 'pending';

    /** Pre-authorisation only. Money is held, not taken. */
    case Authorized = 'authorized';

    /** The paid state. */
    case Settled = 'settled';

    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Error = 'error';

    /** Whether this status means the order should be marked paid. */
    public function isPaid(): bool
    {
        return $this === self::Settled;
    }

    /** Whether this status means the payment will not complete. */
    public function isFailure(): bool
    {
        return in_array($this, [self::Rejected, self::Cancelled, self::Error], true);
    }
}
