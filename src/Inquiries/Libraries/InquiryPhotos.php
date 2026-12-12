<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Libraries;

use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Exceptions\InquiryException;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\ComplaintPhotos;

/**
 * Photos and sketches of a request, handled exactly like complaint photos
 * (ComplaintPhotos): the type is read from the content and must be JPEG,
 * PNG or WebP, size and dimensions are limited, GD re-encodes the image as
 * a new JPEG without metadata under a random name, outside the web root
 * (Inquiries::$photoPath). Only the admin sees them, through a controller.
 *
 * @internal
 */
final readonly class InquiryPhotos
{
    private InquiriesConfig $config;
    private ComplaintPhotos $photos;

    public function __construct(?InquiriesConfig $config = null)
    {
        $this->config = $config ?? config(InquiriesConfig::class);

        $returns                  = new ReturnsConfig();
        $returns->photoPath       = $this->config->photoPath;
        $returns->photoMaxBytes   = $this->config->photoMaxBytes;
        $returns->photoMaxSide    = $this->config->photoMaxSide;
        $returns->photoMaxPixels  = $this->config->photoMaxPixels;
        $returns->photoStoredSide = $this->config->photoStoredSide;
        $returns->photoQuality    = $this->config->photoQuality;

        $this->photos = new ComplaintPhotos($returns);
    }

    /**
     * Refuses the files store() would refuse without decoding them (too
     * many, too large, a wrong type or too many pixels), before anything
     * is decoded or counted.
     *
     * @param list<string> $files readable files, e.g. UploadedFile::getTempName() after isValid()
     *
     * @throws InquiryException when there are too many files or one is refused
     */
    public function checkAll(array $files): void
    {
        if (count($files) > $this->config->maxPhotos) {
            throw InquiryException::forKey('photos', 'tooManyPhotos', [$this->config->maxPhotos]);
        }

        foreach ($files as $index => $file) {
            try {
                $this->photos->check($file);
            } catch (ReturnsException $e) {
                throw InquiryException::forKey('photos', 'photo', [$index + 1, implode(' ', $e->getErrors())]);
            }
        }
    }

    /**
     * Checks and stores the files, all or none.
     *
     * @param list<string> $files readable files, e.g. UploadedFile::getTempName() after isValid()
     *
     * @return list<string> the stored paths, relative to the photo directory
     *
     * @throws InquiryException when there are too many files or one is refused
     */
    public function storeAll(array $files): array
    {
        if (count($files) > $this->config->maxPhotos) {
            throw InquiryException::forKey('photos', 'tooManyPhotos', [$this->config->maxPhotos]);
        }

        $stored = [];

        foreach ($files as $index => $file) {
            try {
                $stored[] = $this->photos->store($file);
            } catch (ReturnsException $e) {
                $this->deleteAll($stored);

                throw InquiryException::forKey('photos', 'photo', [$index + 1, implode(' ', $e->getErrors())]);
            }
        }

        return $stored;
    }

    /**
     * The stored file of a path, or null when the path is not one this
     * class wrote or the file is gone.
     */
    public function file(?string $path): ?string
    {
        return $this->photos->file($path);
    }

    /**
     * @param list<string> $paths
     */
    public function deleteAll(array $paths): void
    {
        foreach ($paths as $path) {
            $this->photos->delete($path);
        }
    }
}
