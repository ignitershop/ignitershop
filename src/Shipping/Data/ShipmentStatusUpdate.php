<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

use IgniterShop\Shipping\Enums\ShipmentStatus;

/**
 * A carrier's answer to "where is the shipment": the normalised status
 * plus the carrier's own code and texts, kept for the staff.
 */
final readonly class ShipmentStatusUpdate
{
    /**
     * @param string      $code       the carrier's status code
     * @param string      $text       the carrier's description, shown to the staff
     * @param string      $label      short name of the status for the order history; falls back to $text
     * @param string|null $occurredAt when the carrier recorded it, Y-m-d H:i:s in the app timezone
     */
    public function __construct(
        public ShipmentStatus $status,
        public string $code,
        public string $text,
        public string $label = '',
        public ?string $occurredAt = null,
    ) {
    }

    public function historyLabel(): string
    {
        foreach ([$this->label, $this->text, $this->code] as $value) {
            if ($value !== '') {
                return $value;
            }
        }

        return $this->status->value;
    }
}
