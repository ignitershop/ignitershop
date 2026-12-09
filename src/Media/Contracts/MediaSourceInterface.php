<?php

declare(strict_types=1);

namespace IgniterShop\Media\Contracts;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Media\Entities\Media;

/**
 * The owner of a kind of file (a `source`, e.g. `product`), registered in
 * Config\Media::$sources by the domain the owner belongs to. The Media
 * domain stores and serves files; the owning domain decides who sees them.
 */
interface MediaSourceInterface
{
    /**
     * Whether the staff member may preview and manage the file in the
     * admin (e.g. holds `catalog.manage` for product documents).
     */
    public function canManage(User $user, Media $media): bool;

    /**
     * Whether the owner itself is shown to the public, so a file marked
     * public may be served to anyone (e.g. the product is published).
     */
    public function isPublished(Media $media): bool;
}
