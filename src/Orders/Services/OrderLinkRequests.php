<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderMailer;

/**
 * "Send me a new link" on the page of an expired order link. A fresh
 * signed link goes to the order's own e-mail address, and only when the
 * address typed in matches it; never to the typed one. The caller answers
 * the same whether a mail went out or not.
 *
 * Throttled per client (Orders::$linkResendsPerHour, every request) and per
 * order (orderAllowed(): one mail every Orders::$linkResendCooldown
 * seconds, at most Orders::$linkResendDailyLimit a day), so neither
 * guessing addresses nor flooding the customer's mailbox works.
 *
 * @internal
 */
final readonly class OrderLinkRequests
{
    private OrdersConfig $config;

    public function __construct(?OrdersConfig $config = null, private ?OrderMailer $mailer = null)
    {
        $this->config = $config ?? config(OrdersConfig::class);
    }

    /**
     * Whether this client may ask now. Counts the request if so.
     */
    public function clientAllowed(string $ipAddress): bool
    {
        return service('throttler')->check('order-link-client-' . ClientAddress::key($ipAddress), max(1, $this->config->linkResendsPerHour), HOUR) !== false;
    }

    /**
     * Queues the `link` e-mail to the order's address when the typed
     * address matches it (case-insensitive) and the order's limits allow.
     * Returns whether a mail was queued, for tests and logs only.
     */
    public function request(Order $order, string $email): bool
    {
        $email = mb_strtolower(trim($email));

        if ($email === '' || $order->email === '' || ! hash_equals(mb_strtolower($order->email), $email)) {
            return false;
        }

        if (! $this->orderAllowed($order)) {
            return false;
        }

        return ($this->mailer ?? new OrderMailer())->queue($order, OrderMailer::LINK);
    }

    /**
     * Whether the order may get another mail of this purpose now: one
     * every Orders::$linkResendCooldown seconds, at most
     * Orders::$linkResendDailyLimit a day. Counts it if so. Other link
     * mails a visitor can trigger (the returns entry link) use it too, each
     * with its own purpose.
     */
    public function orderAllowed(Order $order, string $purpose = 'link'): bool
    {
        $key       = 'order-' . $purpose . '-order-' . $order->id;
        $throttler = service('throttler');

        if ($throttler->check($key . '-cooldown', 1, max(1, $this->config->linkResendCooldown)) === false) {
            return false;
        }

        return $throttler->check($key . '-daily', max(1, $this->config->linkResendDailyLimit), DAY) !== false;
    }
}
