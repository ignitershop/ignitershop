<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Entities;

use CodeIgniter\Entity\Entity;

/**
 * A photo a customer added to a review. `path` is the random stem of its
 * files (ImageProcessor); the renditions follow from it and the width.
 *
 * @property bool   $has_webp
 * @property int    $height
 * @property int    $id
 * @property string $path
 * @property int    $position
 * @property int    $review_id
 * @property int    $width
 */
class ReviewPhoto extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'        => '?int',
        'review_id' => 'int',
        'path'      => 'string',
        'width'     => 'int',
        'height'    => 'int',
        'has_webp'  => 'bool',
        'position'  => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];
}
