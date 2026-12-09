<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\I18n\Time;
use IgniterShop\Core\Libraries\SignedUrls;
use IgniterShop\Inquiries\Entities\Inquiry;
use Michalsn\CodeIgniterSignedUrl\Config\Services;
use Michalsn\CodeIgniterSignedUrl\Config\SignedUrl as SignedUrlConfig;
use Michalsn\CodeIgniterSignedUrl\Exceptions\SignedUrlException;

/**
 * The customer's link to a quote, e-mailed with it. It is a signed URL that
 * expires at the end of the quote's last valid day; the public id alone
 * opens nothing. The accept form posts to a signed URL with the same
 * expiry.
 *
 * @internal
 */
final class QuoteLinks
{
    public const string VALID   = 'valid';
    public const string EXPIRED = 'expired';
    public const string INVALID = 'invalid';

    public function pageUrl(Inquiry $inquiry): string
    {
        return $this->signed('quote', $inquiry);
    }

    public function acceptUrl(Inquiry $inquiry): string
    {
        return $this->signed('quote-accept', $inquiry);
    }

    /**
     * Checks the request's signature: VALID, EXPIRED (a genuine link past
     * its expiry: the signature is checked first) or INVALID.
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

    private function signed(string $route, Inquiry $inquiry): string
    {
        $until   = $inquiry->validUntilTime();
        $seconds = $until instanceof Time ? $until->getTimestamp() - Time::now()->getTimestamp() : 0;

        return Services::signedurl()
            ->setExpiration(max(60, $seconds))
            ->urlTo($route, $inquiry->public_id);
    }
}
