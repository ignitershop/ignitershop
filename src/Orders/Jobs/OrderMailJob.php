<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Orders\Libraries\OrderMailer;
use RuntimeException;

/**
 * Sends one order e-mail. Payload: {order_id, mail} where mail is one of
 * OrderMailer::MAILS. Registered as `order-mail` in the domain Registrar.
 *
 * @internal
 */
final class OrderMailJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $orderId = (int) ($this->data['order_id'] ?? 0);
        $mail    = (string) ($this->data['mail'] ?? '');

        if ($orderId < 1 || $mail === '') {
            throw new RuntimeException('OrderMailJob: missing order_id or mail.');
        }

        (new OrderMailer())->send($orderId, $mail);
    }
}
