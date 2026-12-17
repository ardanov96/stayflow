<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

/**
 * The kind of payment record on a folio (task P2-11).
 */
enum PaymentKind: string
{
    /** Settles charges currently owed on the folio. */
    case Payment = 'payment';

    /** Advance payment collected before or against stay obligations. */
    case Deposit = 'deposit';

    /** Money returned to the guest against previously collected funds. */
    case Refund = 'refund';
}
