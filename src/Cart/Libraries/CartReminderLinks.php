<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use IgniterShop\Cart\Config\CartReminders;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Services\ReminderOptouts;
use IgniterShop\Core\Libraries\SignedUrls;
use Michalsn\CodeIgniterSignedUrl\Config\Services;
use Michalsn\CodeIgniterSignedUrl\Config\SignedUrl as SignedUrlConfig;
use Michalsn\CodeIgniterSignedUrl\Exceptions\SignedUrlException;

/**
 * The signed links in a cart reminder:
 *
 * - restore: opens the cart in the visitor's browser; expires after
 *   CartReminders::$linkLifetimeHours;
 * - unsubscribe: stops cart reminders to the address; never expires, so an
 *   old e-mail can still be unsubscribed from. It carries only the hash of
 *   the address.
 *
 * The cart's public id or the hash alone open nothing.
 *
 * @internal
 */
final readonly class CartReminderLinks
{
    public const string VALID   = 'valid';
    public const string EXPIRED = 'expired';
    public const string INVALID = 'invalid';

    private CartReminders $config;

    public function __construct(?CartReminders $config = null)
    {
        $this->config = $config ?? CartReminders::current();
    }

    public function restoreUrl(Cart $cart): string
    {
        return Services::signedurl()
            ->setExpiration(max(1, $this->config->linkLifetimeHours) * HOUR)
            ->urlTo('cart-restore', $cart->public_id);
    }

    public function unsubscribeUrl(string $email): string
    {
        return Services::signedurl()
            ->setExpiration(null)
            ->urlTo('cart-unsubscribe', ReminderOptouts::hash($email));
    }

    /**
     * Checks the request's signature: VALID, EXPIRED (a genuine link past
     * its expiry: the signature is checked first) or INVALID.
     */
    public function check(IncomingRequest $request): string
    {
        $signature = $request->getGet(config(SignedUrlConfig::class)->signatureKey);

        if (! is_string($signature) || $signature === '') {
            return self::INVALID;
        }

        try {
            return SignedUrls::verify($request) ? self::VALID : self::INVALID;
        } catch (SignedUrlException $e) {
            return $e->getMessage() === lang('SignedUrl.urlExpired') ? self::EXPIRED : self::INVALID;
        }
    }
}
