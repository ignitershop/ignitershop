<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Wishlist\Libraries\WishlistOfferMailer;
use RuntimeException;

/**
 * Sends one wishlist offer. Payload: {offer_id, customer_id}. Registered
 * as `wishlist-offer` in the domain Registrar.
 *
 * @internal
 */
final class WishlistOfferJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $offerId    = (int) ($this->data['offer_id'] ?? 0);
        $customerId = (int) ($this->data['customer_id'] ?? 0);

        if ($offerId < 1 || $customerId < 1) {
            throw new RuntimeException('WishlistOfferJob: missing offer_id or customer_id.');
        }

        (new WishlistOfferMailer())->send($offerId, $customerId);
    }
}
