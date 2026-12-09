<?php

declare(strict_types=1);

use IgniterShop\Core\Libraries\SlotRenderer;

if (! function_exists('slot')) {
    /**
     * The cells other domains registered for a place in this view
     * (IgniterShop\Core\Config\Slots), e.g.
     * `slot('orders.admin.show', ['order' => $order])`. Empty when no
     * cell is registered.
     *
     * @param array<string, mixed> $params passed to each cell by name
     */
    function slot(string $name, array $params = []): string
    {
        return (new SlotRenderer())->render($name, $params);
    }
}
