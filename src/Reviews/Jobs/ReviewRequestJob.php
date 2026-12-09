<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Reviews\Libraries\ReviewRequestMailer;
use RuntimeException;

/**
 * Sends one review request. Payload: {order_id}. Registered as
 * `review-request` in the domain Registrar.
 *
 * @internal
 */
final class ReviewRequestJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $orderId = (int) ($this->data['order_id'] ?? 0);

        if ($orderId < 1) {
            throw new RuntimeException('ReviewRequestJob: missing order_id.');
        }

        (new ReviewRequestMailer())->send($orderId);
    }
}
