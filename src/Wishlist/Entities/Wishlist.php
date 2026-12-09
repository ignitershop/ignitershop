<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * A wishlist. Only `public_id` (a ULID) is ever shown to the browser.
 *
 * @property Time|null $created_at
 * @property int       $id
 * @property string    $locale
 * @property string    $public_id
 * @property Time|null $updated_at
 * @property int|null  $user_id
 */
class Wishlist extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'        => 'int',
        'public_id' => 'string',
        'user_id'   => '?int',
    ];

    public function isGuest(): bool
    {
        return $this->user_id === null;
    }
}
