<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Enums;

/**
 * Fulfilment status of an order:
 *
 *     pending → processing → shipped → completed
 *
 * and any status that is not final may go to cancelled. Completed and
 * cancelled are final. The OrderStatus service is the only writer.
 */
enum Status: string
{
    case Pending    = 'pending';
    case Processing = 'processing';
    case Shipped    = 'shipped';
    case Completed  = 'completed';
    case Cancelled  = 'cancelled';

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }

    /**
     * Statuses this one may change to.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Pending                    => [self::Processing, self::Cancelled],
            self::Processing                 => [self::Shipped, self::Cancelled],
            self::Shipped                    => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canChangeTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    public function label(?string $locale = null): string
    {
        return lang('Orders.status.' . $this->value, [], $locale);
    }

    /**
     * Tabler classes of the status badge: the colour only, the label is
     * always shown as text.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Pending    => 'bg-yellow-lt',
            self::Processing => 'bg-blue-lt',
            self::Shipped    => 'bg-azure-lt',
            self::Completed  => 'bg-green-lt',
            self::Cancelled  => 'bg-secondary-lt',
        };
    }
}
