<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Orders\Config\Orders;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderNextSteps;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Payments\BankAccountFixtures;
use Tests\Support\Settings\VatModeFixtures;

/**
 * The lead time of made-to-order lines: kept on the order line when it is
 * placed, and the largest one sets the dispatch date of "What happens next",
 * the shop-wide dispatch time standing in for a line without one.
 *
 * @internal
 */
final class OrderLeadTimeTest extends DatabaseTestCase
{
    use BankAccountFixtures;
    use CartFixtures;
    use OrderFixtures;
    use VatModeFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    protected function tearDown(): void
    {
        $this->forgetVatMode();
        $this->forgetBankAccount();

        parent::tearDown();
    }

    public function testAMadeToOrderLineKeepsItsLeadTime(): void
    {
        $order = $this->placed([$this->madeToOrder(7) => 1]);

        $this->assertSame([7], $this->leadTimes($order));
    }

    public function testALineWithoutALeadTimeKeepsNone(): void
    {
        $order = $this->placed([$this->madeToOrder(null) => 1, $this->inStock() => 1]);

        $this->assertSame([null, null], $this->leadTimes($order));
    }

    public function testAnInStockLineIgnoresALeadTimeSetOnTheVariant(): void
    {
        $order = $this->placed([$this->inStock(9) => 1]);

        $this->assertSame([null], $this->leadTimes($order));
    }

    public function testEditingTheVariantLaterDoesNotMoveTheOrder(): void
    {
        $variantId = $this->madeToOrder(5);
        $order     = $this->placed([$variantId => 1]);

        model(ProductVariantModel::class, false)->update($variantId, ['lead_time_days' => 30]);

        $this->assertSame([5], $this->leadTimes($order));
        $this->assertSame('2026-12-18', $this->dispatchDate($order, null)); // Friday 11th + 5 working days
    }

    public function testTheLongestLeadTimeOfTheItemsWins(): void
    {
        $order = $this->placed([$this->madeToOrder(3) => 1, $this->madeToOrder(7) => 1]);

        $this->assertSame('2026-12-22', $this->dispatchDate($order, 2));
        $this->assertSame(7, $this->steps($order, 2)['days']);
    }

    public function testALineWithoutALeadTimeCountsTheShopWideTime(): void
    {
        $order = $this->placed([$this->madeToOrder(3) => 1, $this->inStock() => 1]);

        $this->assertSame('2026-12-18', $this->dispatchDate($order, 5)); // the shop-wide 5 is longer than 3
        $this->assertSame('2026-12-16', $this->dispatchDate($order, 1)); // 3 is longer than the shop-wide 1
    }

    public function testALeadTimeBeatsAShorterOrLongerShopWideTimeWhenEveryLineHasOne(): void
    {
        $order = $this->placed([$this->madeToOrder(3) => 1]);

        $this->assertSame('2026-12-16', $this->dispatchDate($order, 10));
        $this->assertSame('2026-12-16', $this->dispatchDate($order, 1));
    }

    public function testALeadTimeShowsADateWithoutTheShopWideSetting(): void
    {
        $order = $this->placed([$this->madeToOrder(3) => 1]);

        $this->assertSame('2026-12-16', $this->dispatchDate($order, null));
        $this->assertSame('2026-12-16', $this->dispatchDate($order, 0));
    }

    public function testWithoutAnyLeadTimeAndShopWideSettingThereIsNoDate(): void
    {
        $order = $this->placed([$this->madeToOrder(null) => 1, $this->inStock() => 1]);

        $this->assertNull($this->dispatchDate($order, null));
        $this->assertNull($this->steps($order, null)['days']);
    }

    public function testAnOrderLineWithoutASnapshotFollowsTheShopWideTime(): void
    {
        $order = $this->placed([$this->madeToOrder(9) => 1]);
        $this->db->table('order_items')->where('order_id', $order->id)->update(['lead_time_days' => null]);

        $this->assertSame([null], $this->leadTimes($order));
        $this->assertSame('2026-12-15', $this->dispatchDate($order, 2));
        $this->assertNull($this->dispatchDate($order, null));
    }

    public function testAZeroLeadTimeIsNotKept(): void
    {
        $variantId = $this->madeToOrder(null);
        $this->db->table('product_variants')->where('id', $variantId)->update(['lead_time_days' => 0]);
        $order = $this->placed([$variantId => 1]);

        $this->assertSame([null], $this->leadTimes($order));
        $this->assertSame('2026-12-15', $this->dispatchDate($order, 2));
        $this->assertNull($this->dispatchDate($order, null));
    }

    public function testAnOrderAwaitingPrepaymentNamesTheLeadTimeAsTheDays(): void
    {
        $order = $this->placed([$this->madeToOrder(4) => 1], false);

        $result = $this->steps($order, null);

        $this->assertTrue($result['awaitingPayment']);
        $this->assertSame(4, $result['days']);
        $this->assertNull($result['date']);
    }

    /**
     * @param array<int, int> $lines variant id => quantity
     */
    private function placed(array $lines, bool $cash = true): Order
    {
        $order = $this->placeOrder($lines, ['email' => 'jana@example.com']);

        if ($cash) {
            $this->db->table('orders')->where('id', $order->id)->update(['payment_method_code' => 'cash_on_delivery']);
        }

        $fresh = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $fresh);
        $fresh->placed_at = Time::parse('2026-12-11 10:00:00'); // a Friday

        return $fresh;
    }

    /**
     * @return array{awaitingPayment: bool, days: int|null, date: Time|null, note: string}
     */
    private function steps(Order $order, ?int $shopWide): array
    {
        $config                        = new Orders();
        $config->shipWithinWorkingDays = $shopWide;

        $result = (new OrderNextSteps($config))->forOrder($order, Time::parse('2026-12-11 12:00:00'));
        $this->assertNotNull($result);

        return $result;
    }

    private function dispatchDate(Order $order, ?int $shopWide): ?string
    {
        return $this->steps($order, $shopWide)['date']?->toDateString();
    }

    /**
     * @return list<int|null>
     */
    private function leadTimes(Order $order): array
    {
        return array_map(static fn ($item): ?int => $item->lead_time_days, model(OrderItemModel::class, false)->forOrder((int) $order->id));
    }

    private function madeToOrder(?int $days): int
    {
        return $this->makeVariant('MTO-' . bin2hex(random_bytes(4)), 2000, ['availability' => 'made_to_order', 'lead_time_days' => $days]);
    }

    private function inStock(?int $leadTime = null): int
    {
        return $this->makeVariant('STK-' . bin2hex(random_bytes(4)), 1000, ['lead_time_days' => $leadTime]);
    }
}
