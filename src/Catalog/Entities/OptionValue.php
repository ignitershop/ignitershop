<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;
use Michalsn\CodeIgniterTranslatable\Traits\TranslatableEntity;

/**
 * One value of an option, e.g. M or Red.
 *
 * @property string                $code
 * @property int                   $id
 * @property int                   $option_id
 * @property int                   $position
 * @property array<string, object> $translations name per locale
 */
class OptionValue extends Entity
{
    use TranslatableEntity;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'        => '?int',
        'option_id' => 'int',
        'code'      => 'string',
        'position'  => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];
}
