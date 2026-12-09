<?php

declare(strict_types=1);

namespace Tests\Support\Returns;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use Config\Encryption;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderStatus;

/**
 * Orders in a given delivery state, made-to-measure products, the seller
 * e-mail and the queued e-mails, for the Returns tests. For classes that
 * also use CartFixtures and OrderFixtures.
 */
trait ReturnsFixtures
{
    private ?string $originalEncryptionKey = null;

    /**
     * An encryption key for the IBAN (the test environment has none).
     */
    protected function useEncryptionKey(): void
    {
        $config                      = config(Encryption::class);
        $this->originalEncryptionKey = $config->key;
        $config->key                 = 'test-key-for-signed-order-urls-0123456789';

        Services::resetSingle('encrypter');
        Services::resetSingle('signedurl');
    }

    protected function restoreEncryptionKey(): void
    {
        config(Encryption::class)->key = (string) $this->originalEncryptionKey;

        Services::resetSingle('encrypter');
        Services::resetSingle('signedurl');
    }

    protected function setSellerEmail(?string $email): void
    {
        if ($email === null) {
            service('settings')->forget('Seller.email');
        } else {
            service('settings')->set('Seller.email', $email);
        }
    }

    protected function makeMadeToMeasure(int $variantId): void
    {
        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $variantId]);
        db_connect()->table('products')->where('id', $productId)->update(['is_made_to_measure' => 1]);
    }

    /**
     * Moves the order to the status through OrderStatus and dates that
     * history entry $daysAgo days back.
     */
    protected function moveOrderTo(Order $order, Status $to, int $daysAgo = 0): Order
    {
        $path = match ($to) {
            Status::Processing => [Status::Processing],
            Status::Shipped    => [Status::Processing, Status::Shipped],
            Status::Completed  => [Status::Processing, Status::Shipped, Status::Completed],
            Status::Cancelled  => [Status::Cancelled],
            Status::Pending    => [],
        };

        foreach ($path as $status) {
            if ($order->status() !== $status) {
                $order = (new OrderStatus())->change($order, $status);
            }
        }

        if ($daysAgo > 0) {
            $this->dateHistory($order, $to, Time::now()->subDays($daysAgo));
        }

        $fresh = model(OrderModel::class, false)->find($order->id);
        assert($fresh instanceof Order);

        return $fresh;
    }

    protected function dateHistory(Order $order, Status $to, Time $at): void
    {
        db_connect()->table('order_status_history')
            ->where('order_id', $order->id)
            ->where('field', 'status')
            ->where('to_status', $to->value)
            ->update(['created_at' => $at->toDateTimeString()]);
    }

    /**
     * Jobs on the e-mail queue with this job name: their data.
     *
     * @return list<array<string, mixed>>
     */
    protected function queuedJobs(string $job): array
    {
        $jobs = [];

        foreach (db_connect()->table('queue_jobs')->where('queue', 'emails')->orderBy('id')->get()->getResultArray() as $row) {
            $payload = json_decode((string) $row['payload'], true);

            if (is_array($payload) && ($payload['job'] ?? null) === $job) {
                $jobs[] = (array) ($payload['data'] ?? []);
            }
        }

        return $jobs;
    }
}
