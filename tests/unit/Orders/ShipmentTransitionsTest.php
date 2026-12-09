<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Libraries\ShipmentTransitions;
use IgniterShop\Shipping\Enums\ShipmentStatus;

/**
 * @internal
 */
final class ShipmentTransitionsTest extends CIUnitTestCase
{
    public function testShipmentStatusesLeadToOrderStatuses(): void
    {
        $this->assertSame(Status::Shipped, ShipmentTransitions::orderStatus(ShipmentStatus::InTransit));
        $this->assertSame(Status::Shipped, ShipmentTransitions::orderStatus(ShipmentStatus::ReadyForPickup));
        $this->assertSame(Status::Completed, ShipmentTransitions::orderStatus(ShipmentStatus::Delivered));

        foreach ([ShipmentStatus::Created, ShipmentStatus::Returning, ShipmentStatus::Returned, ShipmentStatus::Cancelled, ShipmentStatus::Unknown] as $status) {
            $this->assertNull(ShipmentTransitions::orderStatus($status), $status->value);
        }
    }

    public function testPathStepsThroughEveryStatus(): void
    {
        $this->assertSame([Status::Processing, Status::Shipped, Status::Completed], ShipmentTransitions::path(Status::Pending, Status::Completed));
        $this->assertSame([Status::Completed], ShipmentTransitions::path(Status::Shipped, Status::Completed));
        $this->assertSame([], ShipmentTransitions::path(Status::Completed, Status::Shipped));
        $this->assertSame([], ShipmentTransitions::path(Status::Cancelled, Status::Shipped));
    }

    public function testFinalStatuses(): void
    {
        $final = array_values(array_filter(ShipmentStatus::cases(), static fn (ShipmentStatus $status): bool => $status->isFinal()));

        $this->assertSame([ShipmentStatus::Delivered, ShipmentStatus::Returned, ShipmentStatus::Cancelled], $final);
    }
}
