<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Enums;

/**
 * How a variant is sold.
 *
 * - InStock: the default; what the customer is told and may buy follows
 *   the stock (track_stock, allow_backorder, stock_on_hand).
 * - MadeToOrder: made for each order. It can always be bought, its stock
 *   is neither checked nor taken, and the customer is told it ships within
 *   the variant's lead time (working days).
 * - Personalized: made to order with the customer's own text (a name, a
 *   date). Like MadeToOrder for stock and lead time, but it never goes into
 *   the cart directly: the customer sends a request, the seller
 *   confirms it with a quote (or declines it), and the accepted quote is
 *   what gets ordered.
 */
enum Availability: string
{
    case InStock      = 'in_stock';
    case MadeToOrder  = 'made_to_order';
    case Personalized = 'personalized';

    /**
     * The values as a comma-separated list, for the in_list validation rule.
     */
    public static function list(): string
    {
        return implode(',', array_column(self::cases(), 'value'));
    }

    /**
     * The stored value, or InStock for anything unknown.
     */
    public static function fromValue(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::InStock;
    }

    /**
     * Made for each order: no stock to check or take, the lead time applies.
     */
    public function isMadeToOrder(): bool
    {
        return $this === self::MadeToOrder || $this === self::Personalized;
    }

    /**
     * Ordered only through a customer request and its quote.
     */
    public function requiresPersonalization(): bool
    {
        return $this === self::Personalized;
    }

    /**
     * The admin label of the setting.
     */
    public function label(): string
    {
        return lang('Catalog.availability.' . $this->value);
    }

    /**
     * What a customer is told about a made-to-order variant, with the lead
     * time when there is one: "Made to order – ships within 10 working days".
     */
    public static function madeToOrderNote(?int $leadTimeDays): string
    {
        return $leadTimeDays !== null && $leadTimeDays > 0
            ? lang('Catalog.availability.madeToOrderDays', [$leadTimeDays])
            : lang('Catalog.availability.madeToOrderNote');
    }
}
