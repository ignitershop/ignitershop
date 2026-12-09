<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * An internal note on an order (staff only), or the record of an edit of
 * its contact details (type `contact`, body: the changed fields).
 *
 * @property string    $body
 * @property Time|null $created_at
 * @property int       $id
 * @property int       $order_id
 * @property string    $type
 * @property Time|null $updated_at
 * @property int|null  $user_id
 */
class OrderNote extends Entity
{
    public const string TYPE_NOTE    = 'note';
    public const string TYPE_CONTACT = 'contact';

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'       => 'int',
        'order_id' => 'int',
        'user_id'  => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];

    public function isNote(): bool
    {
        return $this->type === self::TYPE_NOTE;
    }

    /**
     * Whether the given staff member may delete it: their own notes only.
     */
    public function isDeletableBy(?int $userId): bool
    {
        return $this->isNote() && $userId !== null && $this->user_id === $userId;
    }

    /**
     * The fields a `contact` record lists.
     *
     * @return list<string>
     */
    public function changedFields(): array
    {
        if ($this->type !== self::TYPE_CONTACT) {
            return [];
        }

        return array_values(array_filter(explode(',', $this->body), static fn (string $field): bool => $field !== ''));
    }
}
