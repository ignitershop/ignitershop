<?php

declare(strict_types=1);

namespace IgniterShop\Media\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Libraries\FileResponse;
use IgniterShop\Media\Libraries\FileServer;
use IgniterShop\Media\Services\MediaService;
use RuntimeException;

/**
 * Any file, public or internal, for staff: `admin/media/{public_id}`.
 * The app already requires a session and `admin.access` for admin*; the
 * domain owning the file decides the rest
 * (MediaSourceInterface::canManage(), e.g. `catalog.manage`). A file the
 * user may not see is a 404, like one that does not exist.
 */
class MediaController extends BaseController
{
    public function show(string $publicId): FileResponse
    {
        $service = new MediaService();
        $media   = $service->findByPublicId($publicId);
        $user    = auth()->user();

        if (! $media instanceof Media || ! $user instanceof User || $service->sourceOf($media)?->canManage($user, $media) !== true) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            return (new FileServer($service->store()))->serve($media, $this->request, $this->request->getGet('download') === '1', 'private, no-cache');
        } catch (RuntimeException $e) {
            log_message('error', 'Media file {id} is missing from the store: {message}', ['id' => $media->public_id, 'message' => $e->getMessage()]);

            throw PageNotFoundException::forPageNotFound();
        }
    }
}
