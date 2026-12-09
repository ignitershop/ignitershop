<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Enums;

/**
 * Status of a withdrawal:
 *
 *     received → goods_received → refunded
 *
 * and received or goods_received → rejected (e.g. made-to-measure goods
 * or a late withdrawal). Refunded and rejected are final.
 */
enum WithdrawalStatus: string
{
    case Received      = 'received';
    case GoodsReceived = 'goods_received';
    case Refunded      = 'refunded';
    case Rejected      = 'rejected';

    /**
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Received                 => [self::GoodsReceived, self::Rejected],
            self::GoodsReceived            => [self::Refunded, self::Rejected],
            self::Refunded, self::Rejected => [],
        };
    }

    public function canChangeTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    public function isFinal(): bool
    {
        return $this->next() === [];
    }

    public function label(?string $locale = null): string
    {
        return lang('Returns.withdrawalStatus.' . $this->value, [], $locale);
    }

    /**
     * Tabler classes of the status badge: the colour only, the label is
     * always shown as text.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Received      => 'bg-yellow-lt',
            self::GoodsReceived => 'bg-blue-lt',
            self::Refunded      => 'bg-green-lt',
            self::Rejected      => 'bg-red-lt',
        };
    }
}
