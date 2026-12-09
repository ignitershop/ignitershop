<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

/**
 * What caused a stock movement, e.g. an order: its type, id and the text
 * the admin shows for it (the order number). The admin links a type to a
 * page through Stock::$referenceRoutes.
 */
final readonly class StockReference
{
    public function __construct(
        public string $type,
        public ?int $id = null,
        public ?string $label = null,
    ) {
    }

    public static function order(int $orderId, string $number): self
    {
        return new self('order', $orderId, $number);
    }
}
