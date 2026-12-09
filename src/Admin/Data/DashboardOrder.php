<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Data;

use CodeIgniter\I18n\Time;

/**
 * An order in the dashboard's latest orders, as plain values: the
 * dashboard does not know the Orders domain's entities.
 */
final readonly class DashboardOrder
{
    /**
     * @param string $statusLabel        translated status
     * @param string $paymentStatusLabel translated payment status
     * @param int    $totalGross         cents
     * @param string $statusBadge        Tabler classes of the status badge (bg-*-lt)
     * @param string $paymentStatusBadge Tabler classes of the payment status badge
     */
    public function __construct(
        public int $id,
        public string $number,
        public Time $placedAt,
        public string $customerName,
        public string $email,
        public string $statusLabel,
        public string $paymentStatusLabel,
        public int $totalGross,
        public string $statusBadge = '',
        public string $paymentStatusBadge = '',
    ) {
    }
}
