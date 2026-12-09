<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;
use Michalsn\CodeIgniterTranslatable\Traits\TranslatableEntity;

/**
 * A node of the category tree. parent_id is null for a top-level category.
 *
 * @property int                   $id
 * @property bool                  $image_has_webp
 * @property int|null              $image_height
 * @property string|null           $image_path     random path of the image files, null without an image
 * @property int|null              $image_width
 * @property bool                  $is_active
 * @property bool                  $is_business    a section for businesses: prices without VAT, here and below
 * @property int|null              $parent_id
 * @property int                   $position
 * @property array<string, object> $translations   name, slug, … per locale
 */
class Category extends Entity
{
    use TranslatableEntity;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'             => '?int',
        'parent_id'      => '?int',
        'position'       => 'int',
        'is_active'      => 'int-bool',
        'is_business'    => 'int-bool',
        'image_width'    => '?int',
        'image_height'   => '?int',
        'image_has_webp' => 'int-bool',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];

    public function hasImage(): bool
    {
        return $this->image_path !== null && $this->image_path !== '';
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }
}
