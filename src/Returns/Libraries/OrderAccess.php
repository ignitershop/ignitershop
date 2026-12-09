<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Session\Session;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;

/**
 * Who may use the withdrawal and complaint forms of an order: the signed-in
 * owner, or a visitor who proved access in this session, either through
 * the signed link from the order page or e-mails (orders/{id}/withdrawal,
 * orders/{id}/complaint). The order number and e-mail (lookup()) only get
 * that link e-mailed to the order's address. The proof is kept in the
 * session for Returns::$accessLifetime seconds.
 *
 * @internal
 */
final readonly class OrderAccess
{
    public const string SESSION_KEY = 'returns_orders';

    private ReturnsConfig $config;

    public function __construct(?ReturnsConfig $config = null)
    {
        $this->config = $config ?? config(ReturnsConfig::class);
    }

    /**
     * Signed URL of an entry route (`order-withdrawal`, `order-complaint`).
     */
    public static function signedUrl(string $route, Order $order): string
    {
        return OrderLinks::sign($route, $order->public_id);
    }

    /**
     * Whether the request may open the order, as for the order page:
     * OrderLinks::VALID (the owner or a valid signature), EXPIRED (a
     * genuine link past its expiry) or INVALID.
     */
    public function entry(Order $order, IncomingRequest $request): string
    {
        return (new OrderLinks())->access($order, $request, self::userId());
    }

    public function grant(Order $order): void
    {
        $grants = $this->grants();

        $grants[(string) $order->id] = time() + $this->config->accessLifetime;
        $this->session()->set(self::SESSION_KEY, $grants);
    }

    public function allows(Order $order): bool
    {
        if ($order->belongsToUser(self::userId())) {
            return true;
        }

        return ($this->grants()[(string) $order->id] ?? 0) >= time();
    }

    /**
     * The order with this number whose e-mail matches (case-insensitive).
     */
    public function lookup(string $number, string $email): ?Order
    {
        $number = trim($number);
        $email  = mb_strtolower(trim($email));

        if (preg_match('/\A\d{10}\z/', $number) !== 1 || $email === '') {
            return null;
        }

        $order = model(OrderModel::class, false)->where('number', $number)->first();

        if (! $order instanceof Order || ! hash_equals(mb_strtolower($order->email), $email)) {
            return null;
        }

        return $order;
    }

    /**
     * Unexpired grants: order id => expiry timestamp.
     *
     * @return array<string, int>
     */
    private function grants(): array
    {
        $stored = $this->session()->get(self::SESSION_KEY);
        $grants = [];

        if (is_array($stored)) {
            foreach ($stored as $orderId => $expires) {
                if (is_int($expires) && $expires >= time()) {
                    $grants[(string) $orderId] = $expires;
                }
            }
        }

        return $grants;
    }

    private function session(): Session
    {
        return service('session');
    }

    private static function userId(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }
}
