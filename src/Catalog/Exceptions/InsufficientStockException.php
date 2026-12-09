<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Exceptions;

use RuntimeException;

/**
 * A guarded stock change would have taken a variant below its floor (no
 * row matched the guarded update), e.g. someone else bought the last
 * pieces. Nothing was changed.
 */
class InsufficientStockException extends RuntimeException
{
    public function __construct(public readonly int $variantId)
    {
        parent::__construct('Not enough stock of variant ' . $variantId . '.');
    }
}
