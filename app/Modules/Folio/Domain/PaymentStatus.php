<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

/**
 * Lifecycle state of a payment, deposit, or refund record (task P2-11).
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case PendingApproval = 'pending_approval';
    case Paid = 'paid';
    case Refunded = 'refunded';
    case Rejected = 'rejected';
    case Failed = 'failed';
}
