<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Orders\Libraries\SellerMailer;
use RuntimeException;

/**
 * Sends one e-mail to the seller. Payload: {order_id, mail, variants}
 * where mail is one of SellerMailer::MAILS. Registered as `seller-mail`
 * in the domain Registrar.
 *
 * @internal
 */
final class SellerMailJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $orderId  = (int) ($this->data['order_id'] ?? 0);
        $mail     = (string) ($this->data['mail'] ?? '');
        $variants = [];

        if ($orderId < 1 || $mail === '') {
            throw new RuntimeException('SellerMailJob: missing order_id or mail.');
        }

        foreach ((array) ($this->data['variants'] ?? []) as $variant) {
            if (is_array($variant)) {
                $variants[] = [
                    'sku'   => (string) ($variant['sku'] ?? ''),
                    'name'  => (string) ($variant['name'] ?? ''),
                    'stock' => (int) ($variant['stock'] ?? 0),
                ];
            }
        }

        (new SellerMailer())->send($orderId, $mail, $variants);
    }
}
