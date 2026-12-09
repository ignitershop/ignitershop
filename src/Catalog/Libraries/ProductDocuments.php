<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use CodeIgniter\Shield\Entities\User;
use Config\Database;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Media\Contracts\MediaSourceInterface;
use IgniterShop\Media\Entities\Media;
use Override;

/**
 * Documents of a product (manuals, data sheets, certificates), stored by
 * the Media domain under the `product` source. Staff with
 * `catalog.manage` manage them; a public one is served while its product
 * is published.
 */
class ProductDocuments implements MediaSourceInterface
{
    public const string SOURCE = 'product';

    #[Override]
    public function canManage(User $user, Media $media): bool
    {
        return $media->source === self::SOURCE && $user->can('catalog.manage');
    }

    #[Override]
    public function isPublished(Media $media): bool
    {
        return $media->source === self::SOURCE && Database::connect()->table('products')
            ->where('id', $media->source_id)
            ->where('status', ProductStatus::Active->value)
            ->where('deleted_at')
            ->countAllResults() > 0;
    }
}
