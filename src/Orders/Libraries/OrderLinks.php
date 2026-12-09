<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use IgniterShop\Core\Libraries\SignedUrls;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use Michalsn\CodeIgniterSignedUrl\Config\Services;
use Michalsn\CodeIgniterSignedUrl\Config\SignedUrl as SignedUrlConfig;
use Michalsn\CodeIgniterSignedUrl\Exceptions\SignedUrlException;

/**
 * The customer's link to their order page. Guests reach it only through a
 * signed URL (sent in the e-mails, shown after checkout); the owner can
 * also open it while signed in. The order's public id alone opens nothing.
 *
 * Every signed link of an order (sign()) expires after
 * Orders::$linkLifetimeDays, read when the link is made. A link signed
 * without an expiry only works while links never expire.
 *
 * @internal
 */
final class OrderLinks
{
    public const string VALID   = 'valid';
    public const string EXPIRED = 'expired';
    public const string INVALID = 'invalid';

    public function signedUrl(Order $order): string
    {
        return self::sign('order-show', $order->public_id);
    }

    /**
     * A signed URL of an order route with the order link lifetime.
     */
    public static function sign(string $route, string ...$params): string
    {
        return Services::signedurl()
            ->setExpiration(self::lifetime())
            ->urlTo($route, ...$params);
    }

    /**
     * Seconds a new link stays valid; null when links never expire.
     */
    public static function lifetime(): ?int
    {
        $days = OrdersConfig::current()->linkLifetimeDays;

        return $days === null || $days < 1 ? null : $days * DAY;
    }

    /**
     * Whether the request may see the order: a valid signature, or the
     * signed-in owner.
     */
    public function canView(Order $order, IncomingRequest $request, ?int $userId): bool
    {
        return $this->access($order, $request, $userId) === self::VALID;
    }

    /**
     * VALID for the signed-in owner or a valid signature, EXPIRED for a
     * genuine link past its expiry, INVALID otherwise.
     */
    public function access(Order $order, IncomingRequest $request, ?int $userId): string
    {
        return $order->belongsToUser($userId) ? self::VALID : $this->check($request);
    }

    /**
     * Checks the request's signature: VALID, EXPIRED (a genuine link past
     * its expiry, or one signed without an expiry while links expire; the
     * signature is checked first) or INVALID.
     */
    public function check(IncomingRequest $request): string
    {
        $config = config(SignedUrlConfig::class);

        if ($request->getGet($config->signatureKey) === null) {
            return self::INVALID;
        }

        $expires = $request->getGet($config->expirationKey);

        try {
            if (! SignedUrls::verify($request)) {
                return self::INVALID;
            }
        } catch (SignedUrlException $e) {
            return $e->getMessage() === lang('SignedUrl.urlExpired') ? self::EXPIRED : self::INVALID;
        }

        // Links from before they expired carry no expiry.
        $hasExpiry = is_string($expires) && (int) $expires > 0;

        return $hasExpiry || self::lifetime() === null ? self::VALID : self::EXPIRED;
    }
}
