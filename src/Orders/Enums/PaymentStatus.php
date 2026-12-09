<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Enums;

/**
 * Status of a payment row. An order's payment_status uses the subset in
 * forOrder(): pending, paid, refunded and failed.
 */
enum PaymentStatus: string
{
    case Pending    = 'pending';
    case Authorized = 'authorized';
    case Paid       = 'paid';
    case Failed     = 'failed';
    case Cancelled  = 'cancelled';
    case Refunded   = 'refunded';

    /**
     * The payment statuses an order can have.
     *
     * @return list<self>
     */
    public static function forOrder(): array
    {
        return [self::Pending, self::Paid, self::Refunded, self::Failed];
    }

    public function label(?string $locale = null): string
    {
        return lang('Orders.paymentStatus.' . $this->value, [], $locale);
    }

    /**
     * Tabler classes of the status badge: the colour only, the label is
     * always shown as text.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Pending                   => 'bg-yellow-lt',
            self::Authorized                => 'bg-blue-lt',
            self::Paid                      => 'bg-green-lt',
            self::Failed                    => 'bg-red-lt',
            self::Cancelled, self::Refunded => 'bg-secondary-lt',
        };
    }
}
