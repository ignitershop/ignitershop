<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use IgniterShop\Core\Libraries\SignedUrls;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;
use Michalsn\CodeIgniterSignedUrl\Config\Services;
use Michalsn\CodeIgniterSignedUrl\Config\SignedUrl as SignedUrlConfig;
use Michalsn\CodeIgniterSignedUrl\Exceptions\SignedUrlException;

/**
 * The link to an order's review page. E-mailed and shown on the order page
 * it is a signed URL that expires after Reviews::$linkLifetimeDays; the
 * signed-in owner of the order opens the page without a signature. The
 * order's public id alone opens nothing. The form posts to the same URL,
 * so a submit carries the same signature.
 *
 * @internal
 */
final readonly class ReviewLinks
{
    public const string VALID   = 'valid';
    public const string EXPIRED = 'expired';
    public const string INVALID = 'invalid';

    private ReviewsConfig $config;

    public function __construct(?ReviewsConfig $config = null)
    {
        $this->config = $config ?? config(ReviewsConfig::class);
    }

    public function signedUrl(Order $order): string
    {
        return Services::signedurl()
            ->setExpiration(max(1, $this->config->linkLifetimeDays) * DAY)
            ->urlTo('review-order', $order->public_id);
    }

    /**
     * The plain URL for the signed-in owner, the signed one for anyone else.
     */
    public function urlFor(Order $order, ?int $userId): string
    {
        return $order->belongsToUser($userId) ? url_to('review-order', $order->public_id) : $this->signedUrl($order);
    }

    /**
     * Checks the request's signature: VALID, EXPIRED (a genuine link past
     * its expiry; the signature is checked first) or INVALID.
     */
    public function check(IncomingRequest $request): string
    {
        if ($request->getGet(config(SignedUrlConfig::class)->signatureKey) === null) {
            return self::INVALID;
        }

        try {
            return SignedUrls::verify($request) ? self::VALID : self::INVALID;
        } catch (SignedUrlException $e) {
            return $e->getMessage() === lang('SignedUrl.urlExpired') ? self::EXPIRED : self::INVALID;
        }
    }
}
