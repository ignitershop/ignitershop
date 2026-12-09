<?php

declare(strict_types=1);

namespace IgniterShop\Media\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Libraries\FileResponse;
use IgniterShop\Media\Libraries\FileServer;
use IgniterShop\Media\Services\MediaService;
use RuntimeException;

/**
 * Public files: `files/{public_id}/{name}`. Only a file marked public
 * whose owner is published (MediaSourceInterface::isPublished()) is
 * served; anything else is a plain 404, so the address does not reveal
 * that a file exists. The name segment is only for people and saved
 * files; the ULID alone finds the file.
 */
class MediaController extends BaseController
{
    public function show(string $publicId, string $name = ''): FileResponse
    {
        $service = new MediaService();
        $media   = $service->findByPublicId($publicId);

        if (! $media instanceof Media || ! $media->is_public || $service->sourceOf($media)?->isPublished($media) !== true) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            return (new FileServer($service->store()))->serve(
                $media,
                $this->request,
                $this->request->getGet('download') === '1',
                'public, max-age=' . max(0, $service->config()->publicMaxAge),
            );
        } catch (RuntimeException $e) {
            log_message('error', 'Media file {id} is missing from the store: {message}', ['id' => $media->public_id, 'message' => $e->getMessage()]);

            throw PageNotFoundException::forPageNotFound();
        }
    }
}
