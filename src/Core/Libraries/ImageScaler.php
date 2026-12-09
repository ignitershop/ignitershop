<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use CodeIgniter\Images\Handlers\BaseHandler;
use CodeIgniter\Images\Image;

/**
 * Scales a decoded upload down before anything else touches it.
 *
 * GD decodes an image at full size. Flattening a transparency or turning a
 * photo upright makes a second buffer of the size of the image at hand, so
 * doing it at full size holds two full-size buffers at once. Scaling down
 * first keeps the peak at one full-size buffer plus a small one.
 *
 * CodeIgniter's handler measures flatten() and later resizes against the
 * size of the file, not of the image it holds. After resizing, the file's
 * size is set to the new one (as the handler's own crop does), so the steps
 * that follow work at the new size.
 */
final class ImageScaler
{
    /**
     * Scales the image down to fit a square of $side pixels, keeping its
     * ratio. An image that already fits is left alone; nothing is upscaled.
     *
     * @param BaseHandler<object> $image
     */
    public static function fit(BaseHandler $image, int $side): void
    {
        $width  = (int) $image->getWidth();
        $height = (int) $image->getHeight();

        if ($side < 1 || ($width <= $side && $height <= $side)) {
            return;
        }

        if ($width >= $height) {
            self::resize($image, $side, max(1, (int) round($height * $side / $width)));

            return;
        }

        self::resize($image, max(1, (int) round($width * $side / $height)), $side);
    }

    /**
     * Resizes the image to exactly $width x $height.
     *
     * @param BaseHandler<object> $image
     */
    public static function resize(BaseHandler $image, int $width, int $height): void
    {
        $image->resize($width, $height);

        $file = $image->getFile();

        if ($file instanceof Image) {
            $file->origWidth  = (int) $image->getWidth();
            $file->origHeight = (int) $image->getHeight();
        }
    }
}
