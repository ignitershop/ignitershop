<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Libraries\OrderSelection;
use IgniterShop\Orders\Libraries\PickList;

/**
 * @internal
 */
final class PickListTest extends CIUnitTestCase
{
    public function testAddsUpLinesBySkuAcrossOrders(): void
    {
        $first  = $this->order(1, '2026000001');
        $second = $this->order(2, '2026000002');

        $rows = PickList::build([$first, $second], [
            1 => [$this->item(1, 'MUG-B', 'Mug', 'blue', 2), $this->item(1, '100', 'Coaster', null, 1)],
            2 => [$this->item(2, 'MUG-B', 'Mug', 'blue', 3), $this->item(2, 'APRON', 'Apron', null, 1)],
        ]);

        $this->assertSame(['100', 'APRON', 'MUG-B'], array_column($rows, 'sku'));
        $this->assertSame(5, $rows[2]['quantity']);
        $this->assertSame('blue', $rows[2]['variant']);
        $this->assertSame(['2026000001', '2026000002'], $rows[2]['orders']);
        $this->assertSame(['2026000001'], $rows[0]['orders']);
        $this->assertSame(7, PickList::total($rows));
    }

    public function testAnOrderWithoutLinesAddsNothing(): void
    {
        $this->assertSame([], PickList::build([$this->order(1, '2026000001')], []));
        $this->assertSame(0, PickList::total([]));
    }

    public function testSelectionKeepsPositiveUniqueIdsOnly(): void
    {
        $this->assertSame([3, 7], OrderSelection::ids(['3', '7', '3', '0', '-1', 'x', '1.5', ['9'], 12]));
        $this->assertSame([], OrderSelection::ids('3'));
        $this->assertSame([], OrderSelection::ids(null));
    }

    private function order(int $id, string $number): Order
    {
        return new Order(['id' => $id, 'number' => $number]);
    }

    private function item(int $orderId, string $sku, string $name, ?string $variant, int $quantity): OrderItem
    {
        return new OrderItem(['order_id' => $orderId, 'sku' => $sku, 'name' => $name, 'variant_label' => $variant, 'quantity' => $quantity]);
    }
}
