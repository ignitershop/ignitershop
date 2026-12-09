<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Config;

use IgniterShop\Catalog\Config\ProductImages;

/**
 * Photos customers add to a review: the same processing and limits as
 * product images (re-encoded, metadata such as GPS dropped), in their own
 * folders. Override in `.env` with the `reviewPhotos.` prefix.
 *
 * Only the renditions of an approved review are in publicPath; those of a
 * pending or rejected review are kept next to the original in
 * originalsPath (Libraries\ReviewPhotoFiles), so they are never served.
 */
class ReviewPhotos extends ProductImages
{
    public string $originalsPath = WRITEPATH . 'media/reviews/';
    public string $publicPath    = FCPATH . 'media/reviews/';
    public string $publicUrl     = 'media/reviews/';

    /**
     * Days after which `reviews:prune-photos` deletes the photos (files and
     * rows) of a rejected review, counted from the rejection. Approving it
     * again before then publishes them again. Null or 0 keeps them.
     */
    public ?int $rejectedPhotoDays = 30;

    /**
     * Anyone with a review link can upload, so the limits are tighter than
     * for product images: a 24 MP photo decodes to about 100-120 MB in GD
     * (4-5 bytes a pixel), and it is scaled down to originalMaxSide before
     * it is turned upright or flattened, so a second buffer stays small.
     */
    public int $maxPixels = 24_000_000;

    public int $originalMaxSide = 2560;

    /**
     * Rendition widths: the thumbnail under the review and the full view.
     *
     * @var list<int>
     */
    public array $widths = [320, 1280];
}
