<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Entities;

use CodeIgniter\Entity\Entity;
use Michalsn\CodeIgniterTranslatable\Traits\TranslatableEntity;

/**
 * A content page. Pages with a code (terms, privacy, …) are referred to by
 * the code and cannot be deleted.
 *
 * @property string|null           $code
 * @property int                   $id
 * @property bool                  $is_published
 * @property int                   $position
 * @property bool                  $show_in_footer
 * @property array<string, object> $translations   title, slug, body, … per locale
 */
class Page extends Entity
{
    use TranslatableEntity;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'             => '?int',
        'code'           => '?string',
        'is_published'   => 'int-bool',
        'show_in_footer' => 'int-bool',
        'position'       => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];

    public function isDeletable(): bool
    {
        return $this->code === null;
    }
}
