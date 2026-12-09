<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;

/**
 * An uploaded product photo. `path` is the random stem of its files; the
 * renditions follow from it and the width (ImageRenditions).
 *
 * @property string|null $alt
 * @property bool        $has_webp
 * @property int         $height
 * @property int         $id
 * @property string      $kind       self::PHOTO, self::RENDER or self::AI_EDITED
 * @property string      $path
 * @property int         $position
 * @property int         $product_id
 * @property int|null    $variant_id
 * @property int         $width
 */
class ProductImage extends Entity
{
    public const string PHOTO  = 'photo';
    public const string RENDER = 'render';

    /**
     * A real photo of the product whose surroundings (background, props,
     * light) were edited with AI; the product itself is unchanged.
     */
    public const string AI_EDITED = 'ai';

    /**
     * @var list<string>
     */
    public const array KINDS = [self::PHOTO, self::RENDER, self::AI_EDITED];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'         => '?int',
        'product_id' => 'int',
        'variant_id' => '?int',
        'path'       => 'string',
        'alt'        => '?string',
        'kind'       => 'string',
        'width'      => 'int',
        'height'     => 'int',
        'has_webp'   => 'bool',
        'position'   => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];
}
