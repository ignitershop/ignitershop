<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Libraries;

use IgniterShop\Catalog\Libraries\ImageProcessor;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Reviews\Config\ReviewPhotos;
use IgniterShop\Reviews\Entities\ReviewPhoto;

/**
 * Where the files of a review photo are. The renditions of a photo are
 * public (ReviewPhotos::$publicPath, served as static files) only while
 * its review is approved; otherwise they are kept next to the original
 * in ReviewPhotos::$originalsPath, outside the web root, so a pending or
 * rejected review's photo URLs stop working.
 *
 * @internal
 */
final readonly class ReviewPhotoFiles
{
    private ReviewPhotos $config;
    private ImageRenditions $renditions;

    public function __construct(?ReviewPhotos $config = null)
    {
        $this->config     = $config ?? config(ReviewPhotos::class);
        $this->renditions = new ImageRenditions($this->config);
    }

    /**
     * Writes a new photo's renditions where its review needs them: in the
     * public folder for a published review, next to the original for one
     * that waits for moderation, so they are never public before approval.
     */
    public function processor(bool $public): ImageProcessor
    {
        if ($public) {
            return new ImageProcessor($this->config);
        }

        $config             = clone $this->config;
        $config->publicPath = $this->config->originalsPath;

        return new ImageProcessor($config);
    }

    /**
     * Moves the renditions into the public folder (the review is approved).
     */
    public function publish(ReviewPhoto $photo): void
    {
        foreach ($this->renditionPairs($photo) as [$public, $hidden]) {
            $this->move($hidden, $public);
        }
    }

    /**
     * Moves the renditions out of the public folder. A file that cannot be
     * moved is deleted rather than left public.
     */
    public function hide(ReviewPhoto $photo): void
    {
        foreach ($this->renditionPairs($photo) as [$public, $hidden]) {
            if (! $this->move($public, $hidden) && is_file($public)) {
                @unlink($public);
            }
        }
    }

    /**
     * A JPEG or WebP rendition of the photo wherever it is now, or null.
     */
    public function rendition(ReviewPhoto $photo, int $width, string $format = ImageRenditions::JPEG): ?string
    {
        if (! in_array($width, $this->renditions->widths($photo->width), true)) {
            return null;
        }

        foreach ([$this->renditions->publicFile($photo->path, $width, $format), $this->hiddenFile($photo->path, $width, $format)] as $file) {
            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Every file of the photo, existing or not, for deleting.
     *
     * @return list<string>
     */
    public function all(ReviewPhoto $photo): array
    {
        $files = (new ImageProcessor($this->config))->filesOf($photo->path, $photo->width);

        foreach ($this->renditionPairs($photo) as [, $hidden]) {
            $files[] = $hidden;
        }

        return $files;
    }

    /**
     * @return list<array{string, string}> public file, hidden file
     */
    private function renditionPairs(ReviewPhoto $photo): array
    {
        $pairs = [];

        foreach ($this->renditions->widths($photo->width) as $width) {
            foreach ([ImageRenditions::JPEG, ImageRenditions::WEBP] as $format) {
                $pairs[] = [$this->renditions->publicFile($photo->path, $width, $format), $this->hiddenFile($photo->path, $width, $format)];
            }
        }

        return $pairs;
    }

    private function hiddenFile(string $path, int $width, string $format): string
    {
        return rtrim($this->config->originalsPath, '/') . '/' . ImageRenditions::file($path, $width, $format);
    }

    /**
     * True when the file is at its target (moved now or nothing to move).
     */
    private function move(string $from, string $to): bool
    {
        if (! is_file($from)) {
            return true;
        }

        $directory = dirname($to);

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            log_message('error', 'Could not create {directory} for a review photo', ['directory' => $directory]);

            return false;
        }

        if (! @rename($from, $to)) {
            log_message('error', 'Could not move a review photo to {directory}', ['directory' => $directory]);

            return false;
        }

        return true;
    }
}
