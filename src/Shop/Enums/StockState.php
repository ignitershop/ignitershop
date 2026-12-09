<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Enums;

use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\Availability;

/**
 * What a customer is told about a variant's availability.
 */
enum StockState: string
{
    case InStock     = 'in_stock';
    case OutOfStock  = 'out_of_stock';
    case Backorder   = 'backorder';
    case MadeToOrder = 'made_to_order';

    /**
     * A made-to-order variant is made to order, whatever its stock. A
     * variant without stock tracking is always in stock. A tracked one
     * with nothing on hand can still be ordered when it allows backorders.
     */
    public static function of(ProductVariant $variant): self
    {
        if ($variant->isMadeToOrder()) {
            return self::MadeToOrder;
        }

        if (! $variant->track_stock || $variant->stock_on_hand > 0) {
            return self::InStock;
        }

        return $variant->allow_backorder ? self::Backorder : self::OutOfStock;
    }

    public function isPurchasable(): bool
    {
        return $this !== self::OutOfStock;
    }

    /**
     * Ordered now, shipped later: on backorder or made to order.
     */
    public function shipsLater(): bool
    {
        return $this === self::Backorder || $this === self::MadeToOrder;
    }

    /**
     * @param int|null $leadTimeDays a made-to-order variant's lead time, working days
     */
    public function label(?int $leadTimeDays = null): string
    {
        return $this === self::MadeToOrder
            ? Availability::madeToOrderNote($leadTimeDays)
            : lang('Shop.stock.' . $this->value);
    }
}
