<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use Michalsn\CodeIgniterSignedUrl\Config\Services;
use Michalsn\CodeIgniterSignedUrl\Config\SignedUrl as SignedUrlConfig;
use Michalsn\CodeIgniterSignedUrl\Exceptions\SignedUrlException;

/**
 * Verifies a signed URL like michalsn/codeigniter-signed-url, but with the
 * HMAC algorithm pinned to SignedUrl::$algorithm. The library takes the
 * algorithm from the URL's own query string when it is there, so a link
 * could pick a weaker one; here a link naming any other algorithm is
 * refused before the signature is checked.
 */
final class SignedUrls
{
    /**
     * @throws SignedUrlException when the URL is not properly signed or has expired
     */
    public static function verify(IncomingRequest $request): bool
    {
        $config    = config(SignedUrlConfig::class);
        $algorithm = $request->getGet($config->algorithmKey);

        if ($algorithm !== null && $algorithm !== $config->algorithm) {
            throw SignedUrlException::forInvalidAlgorithm();
        }

        return Services::signedurl()->verify($request);
    }
}
