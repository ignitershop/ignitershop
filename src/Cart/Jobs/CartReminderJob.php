<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Cart\Libraries\CartReminderMailer;
use RuntimeException;

/**
 * Sends one cart reminder. Payload: {cart_id, number}, see
 * CartReminderMailer. Registered as `cart-reminder` in the domain Registrar.
 *
 * @internal
 */
final class CartReminderJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $cartId = (int) ($this->data['cart_id'] ?? 0);
        $number = (int) ($this->data['number'] ?? 1);

        if ($cartId < 1) {
            throw new RuntimeException('CartReminderJob: missing cart_id.');
        }

        (new CartReminderMailer())->send($cartId, $number);
    }
}
