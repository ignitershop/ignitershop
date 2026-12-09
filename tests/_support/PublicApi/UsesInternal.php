<?php

declare(strict_types=1);

namespace Tests\Support\PublicApi;

use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Services\CartService;

/**
 * Scanned by PublicApiTest: one public class (CartLine), one internal
 * (CartService).
 */
final class UsesInternal
{
    public function line(?CartLine $line): ?CartLine
    {
        return $line;
    }

    public function service(): string
    {
        return CartService::class;
    }
}
