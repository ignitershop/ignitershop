<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;
use Michalsn\CodeIgniterTranslatable\Traits\TranslatableEntity;

/**
 * An option a product varies by, e.g. Size or Colour.
 *
 * @property string                $code
 * @property int                   $id
 * @property int                   $position
 * @property array<string, object> $translations name per locale
 */
class Option extends Entity
{
    use TranslatableEntity;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'       => '?int',
        'code'     => 'string',
        'position' => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];
}
