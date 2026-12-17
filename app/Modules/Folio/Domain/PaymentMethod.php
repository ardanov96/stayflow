<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;

/**
 * Payment tender methods supported on a folio (task P2-11).
 *
 * Offline card payments record only the tender method and an optional
 * POS terminal approval/receipt reference — never raw card data (PCI SAQ-A).
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case OfflineCard = 'offline_card';
    case Gateway = 'gateway';

    /**
     * @return list<self>
     */
    public static function staffMethods(): array
    {
        return [
            self::Cash,
            self::BankTransfer,
            self::OfflineCard,
        ];
    }

    /**
     * @return list<string>
     */
    public static function staffMethodValues(): array
    {
        return array_map(static fn (self $method): string => $method->value, self::staffMethods());
    }

    public static function fromStaffInput(string $value): self
    {
        $method = self::tryFrom($value);

        if ($method === null || ! $method->isStaffOffline()) {
            throw PaymentRuleViolationException::unsupportedStaffMethod($value);
        }

        return $method;
    }

    public function isStaffOffline(): bool
    {
        return match ($this) {
            self::Cash, self::BankTransfer, self::OfflineCard => true,
            self::Gateway => false,
        };
    }
}
