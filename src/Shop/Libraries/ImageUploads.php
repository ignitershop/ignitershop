<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use IgniterShop\Shop\Exceptions\SiteImageException;
use IgniterShop\Shop\Services\SiteImages;

/**
 * The picture uploads of an admin form with image fields: each field has a
 * file input (`uploads[<field>]`, `uploads[<field>][<row>][<column>]` in
 * rows) beside its path. An uploaded picture is stored by SiteImages and
 * its path replaces the field's value.
 *
 * @internal
 */
final readonly class ImageUploads
{
    public function __construct(private RequestInterface $request, private SiteImages $images = new SiteImages())
    {
    }

    /**
     * The stored path of the file sent under a name (dot syntax, e.g.
     * `uploads.logo`), or null when none was chosen.
     *
     * @throws SiteImageException
     */
    public function take(string $name): ?string
    {
        if (! $this->request instanceof IncomingRequest) {
            return null;
        }

        $file = $this->request->getFile($name);

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new SiteImageException(lang('Shop.siteImages.errors.tooLarge', [$this->images->maxMegabytes()]));
        }

        if (! $file->isValid()) {
            throw new SiteImageException(lang('Shop.siteImages.errors.missing'));
        }

        return $this->images->store($file->getTempName());
    }
}
