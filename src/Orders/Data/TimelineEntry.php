<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Data;

use CodeIgniter\I18n\Time;

/**
 * One event on an order's admin timeline (OrderTimeline): a status or
 * payment change, an online payment or refund, the shipment, an internal
 * note or an edit of the contact details.
 */
final readonly class TimelineEntry
{
    public const string TYPE_STATUS      = 'status';
    public const string TYPE_PAYMENT     = 'payment';
    public const string TYPE_TRANSACTION = 'transaction';
    public const string TYPE_SHIPMENT    = 'shipment';
    public const string TYPE_NOTE        = 'note';
    public const string TYPE_CONTACT     = 'contact';

    /**
     * @param string      $title     what happened, translated
     * @param string|null $detail    a note or the text of a staff note
     * @param string      $author    who did it: a staff member or the shop
     * @param int|null    $noteId    the note, for a staff note
     * @param bool        $deletable whether the viewer may delete the note
     */
    public function __construct(
        public string $type,
        public Time $at,
        public string $title,
        public ?string $detail,
        public string $author,
        public ?int $noteId = null,
        public bool $deletable = false,
    ) {
    }

    /**
     * Tabler icon of the entry.
     */
    public function icon(): string
    {
        return match ($this->type) {
            self::TYPE_STATUS      => 'progress',
            self::TYPE_PAYMENT     => 'cash',
            self::TYPE_TRANSACTION => 'credit-card',
            self::TYPE_SHIPMENT    => 'truck-delivery',
            self::TYPE_CONTACT     => 'address-book',
            default                => 'message',
        };
    }
}
