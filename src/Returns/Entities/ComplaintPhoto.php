<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Entities;

use CodeIgniter\Entity\Entity;

/**
 * A photo of a complaint. `path` is relative to Returns::$photoPath
 * (ComplaintPhotos).
 *
 * @property int    $complaint_id
 * @property int    $id
 * @property string $path
 * @property int    $position
 */
class ComplaintPhoto extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'           => 'int',
        'complaint_id' => 'int',
        'path'         => 'string',
        'position'     => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];
}
