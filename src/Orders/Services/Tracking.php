<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Database\BaseConnection;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderModel;

/**
 * The parcel tracking of an order: a number and a link.
 *
 * The link is the one the staff enter, or else the shipping method's
 * template: `tracking_url` in the method's `config` JSON, with `{number}`
 * replaced by the (URL-encoded) tracking number, e.g.
 * "https://tracking.example.com/?parcel={number}".
 *
 * These columns are what the customer sees (order page, shipped e-mail).
 * A carrier's new shipment sets them; a manual shipment is kept in step
 * with them (Shipments::recordTracking()).
 *
 * @internal
 */
final readonly class Tracking
{
    public const string PLACEHOLDER = '{number}';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Saves the tracking; an empty number clears it.
     *
     * @throws OrderException when the number or the link is invalid
     */
    public function save(Order $order, ?string $number, ?string $url = null): Order
    {
        $number = trim((string) $number);
        $url    = trim((string) $url);

        if ($number !== '' && preg_match('/\A[A-Za-z0-9 ._\/-]{1,64}\z/', $number) !== 1) {
            throw OrderException::withErrors(['tracking_number' => lang('Orders.errors.trackingNumber')]);
        }

        if ($url !== '' && (! self::isHttpsUrl($url) || mb_strlen($url) > 500)) {
            throw OrderException::withErrors(['tracking_url' => lang('Orders.errors.trackingUrl')]);
        }

        if ($number === '') {
            $row = ['tracking_number' => null, 'tracking_url' => null];
        } else {
            $row = ['tracking_number' => $number, 'tracking_url' => $url !== '' ? $url : $this->templateUrl($order->shipping_method_code, $number)];
        }

        $orders = model(OrderModel::class, false);
        $orders->update($order->id, $row);

        $order = $orders->find($order->id);
        assert($order instanceof Order);

        // The order's tracking is what customers see (order page, shipped
        // e-mail); a manual shipment mirrors it for the staff screens.
        (new Shipments())->recordTracking($order);

        return $order;
    }

    /**
     * The link from the shipping method's template, or null without one.
     */
    public function templateUrl(string $shippingMethodCode, string $number): ?string
    {
        $row = $this->db->table('shipping_methods')
            ->select('config')
            ->where('code', $shippingMethodCode)
            ->get()
            ->getRowArray();

        $config   = $row !== null && is_string($row['config']) ? json_decode($row['config'], true) : null;
        $template = is_array($config) ? ($config['tracking_url'] ?? null) : null;

        if (! is_string($template) || ! str_contains($template, self::PLACEHOLDER)) {
            return null;
        }

        $url = str_replace(self::PLACEHOLDER, rawurlencode($number), $template);

        return self::isHttpsUrl($url) ? $url : null;
    }

    private static function isHttpsUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false && str_starts_with(strtolower($url), 'https://');
    }
}
