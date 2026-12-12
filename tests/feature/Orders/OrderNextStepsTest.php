<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Core\Libraries\WeekendCalendar;
use IgniterShop\Orders\Config\Orders;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\OrderNextSteps;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Payments\BankAccountFixtures;
use Tests\Support\Settings\VatModeFixtures;

/**
 * "What happens next" on the order page: the expected dispatch date from the
 * shop-wide dispatch time (opt-in), and the made-to-order text.
 *
 * @internal
 */
final class OrderNextStepsTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use BankAccountFixtures;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use SignsUrls;
    use VatModeFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();
        setting('Orders.shipWithinWorkingDays', 2);
    }

    protected function tearDown(): void
    {
        auth()->logout();
        $this->restoreSigningKey();
        $this->forgetVatMode();
        $this->forgetBankAccount();

        parent::tearDown();
    }

    public function testAPaidOrderShowsTheDispatchDateAndTheMadeToOrderText(): void
    {
        setting('Orders.madeToOrderNote', 'Made-to-order pieces take two weeks longer.');
        $order = $this->paidOrder();
        $date  = service('workingDayCalendar')->addWorkingDays($order->placed_at, 2);

        $body = (string) $this->get($this->url($order))->response()->getBody();

        $this->assertStringContainsString('data-next-steps', $body);
        $this->assertStringContainsString(lang('Orders.nextSteps.title'), $body);
        $this->assertStringContainsString(lang('Orders.nextSteps.dispatchBy', [$date->toLocalizedString(lang('App.formats.date'))]), $body);
        $this->assertStringContainsString('Made-to-order pieces take two weeks longer.', $body);
        // First on the page: before the order facts
        $this->assertLessThan(strpos($body, 'data-order-facts'), strpos($body, 'data-next-steps'));
    }

    public function testTheTextIsEscaped(): void
    {
        setting('Orders.madeToOrderNote', '<b>Slow</b>');

        $body = (string) $this->get($this->url($this->paidOrder()))->response()->getBody();

        $this->assertStringContainsString('&lt;b&gt;Slow&lt;/b&gt;', $body);
        $this->assertStringNotContainsString('<b>Slow</b>', $body);
        $this->assertMatchesRegularExpression('/data-next-step="note" class="whitespace-pre-line"/', $body);
        $this->assertStringContainsString('aria-labelledby="next-steps-title"', $body);
    }

    public function testAProcessingOrderShowsTheBlock(): void
    {
        $order = (new OrderStatus())->change($this->paidOrder(), Status::Processing);

        $body = (string) $this->get($this->url($order))->response()->getBody();

        $this->assertStringContainsString('data-next-step="dispatch"', $body);
    }

    public function testTheSignedInOwnerSeesTheBlockInTheAccount(): void
    {
        $user  = $this->makeUser();
        $order = $this->placeOrder([$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => 'jana@example.com', 'userId' => (int) $user->id]);
        $this->db->table('orders')->where('id', $order->id)->update(['payment_status' => 'paid']);

        $body = (string) $this->actingAs($user)->get('orders/' . $order->public_id)->response()->getBody();

        $this->assertStringContainsString('data-next-steps', $body);
        $this->assertStringContainsString('panel px-5 py-4', $body);
        $this->assertStringContainsString('data-next-step="dispatch"', $body);
    }

    public function testACashOnDeliveryOrderCountsFromTheOrderAndIsNotAwaitingPayment(): void
    {
        $order = $this->order();
        $this->db->table('orders')->where('id', $order->id)->update(['payment_method_code' => 'cash_on_delivery']);

        $body = (string) $this->get($this->url($order))->response()->getBody();

        $this->assertStringContainsString('data-next-step="dispatch"', $body);
        $this->assertStringNotContainsString(lang('Orders.nextSteps.awaitingPayment'), $body);
    }

    public function testAPrepaidOrderCountsFromTheLatePayment(): void
    {
        $order            = $this->paidOrder();
        $order->placed_at = Time::parse('2026-12-01 10:00:00');
        $this->paidAt($order, '2026-12-03 08:00:00');
        $this->paidAt($order, '2026-12-14 09:00:00'); // paid again after a refund: the latest counts

        $result = (new OrderNextSteps($this->config()))->forOrder($order, Time::parse('2026-12-14 12:00:00'));

        $this->assertNotNull($result);
        $this->assertSame('2026-12-16', $result['date']?->toDateString());
    }

    public function testAPrepaidOrderWithoutAPaymentEntryCountsFromTheOrder(): void
    {
        $order            = $this->paidOrder();
        $order->placed_at = Time::parse('2026-12-11 10:00:00');

        $result = (new OrderNextSteps($this->config()))->forOrder($order, Time::parse('2026-12-11 12:00:00'));

        $this->assertSame('2026-12-15', $result['date']?->toDateString());
    }

    public function testAnOrderPlacedNearMidnightInBratislavaCountsFromTheNextWorkingDay(): void
    {
        $order            = $this->cashOrder();
        $order->placed_at = Time::parse('2026-12-11 23:30:00', 'Europe/Bratislava'); // Friday night

        $result = (new OrderNextSteps($this->config()))->forOrder($order, Time::parse('2026-12-11 23:45:00', 'Europe/Bratislava'));

        $this->assertSame('2026-12-15', $result['date']?->toDateString());
    }

    public function testAnOrderPlacedOnAWeekendCountsFromMonday(): void
    {
        $order            = $this->cashOrder();
        $order->placed_at = Time::parse('2026-12-12 10:00:00'); // Saturday

        $result = (new OrderNextSteps($this->config()))->forOrder($order, Time::parse('2026-12-12 12:00:00'));

        $this->assertSame('2026-12-15', $result['date']?->toDateString());
    }

    public function testAHolidayOfTheCalendarIsSkipped(): void
    {
        $calendar = new class () extends WeekendCalendar {
            public function isHoliday(Time $day): bool
            {
                return $day->toDateString() === '2026-12-15';
            }
        };

        $order            = $this->cashOrder();
        $order->placed_at = Time::parse('2026-12-11 10:00:00'); // Friday: Monday 14th, then the holiday is skipped

        $result = (new OrderNextSteps($this->config(), $calendar))->forOrder($order, Time::parse('2026-12-11 12:00:00'));

        $this->assertSame('2026-12-16', $result['date']?->toDateString());
    }

    public function testTheDispatchTimeIsOptIn(): void
    {
        $this->assertNull((new Orders())->shipWithinWorkingDays);
    }

    public function testWithoutADispatchTimeThereIsNoDate(): void
    {
        setting('Orders.shipWithinWorkingDays', null);

        $body = (string) $this->get($this->url($this->paidOrder()))->response()->getBody();

        $this->assertStringContainsString('data-next-steps', $body);
        $this->assertStringNotContainsString('data-next-step="dispatch"', $body);
        $this->assertStringNotContainsString('data-next-step="note"', $body);
    }

    public function testAnOrderAwaitingPrepaymentPromisesNoDate(): void
    {
        $body = (string) $this->get($this->url($this->order()))->response()->getBody();

        $this->assertStringContainsString(lang('Orders.nextSteps.awaitingPayment'), $body);
        $this->assertStringContainsString(lang('Orders.nextSteps.afterPayment', [2]), $body);
        $this->assertStringNotContainsString(lang('Orders.nextSteps.dispatchBy', ['']), $body);
    }

    public function testAShippedOrderHasNoBlock(): void
    {
        $order = (new OrderStatus())->change((new OrderStatus())->change($this->paidOrder(), Status::Processing), Status::Shipped);

        $this->assertStringNotContainsString('data-next-steps', (string) $this->get($this->url($order))->response()->getBody());
    }

    public function testACancelledOrderHasNoBlock(): void
    {
        $order = (new OrderStatus())->change($this->paidOrder(), Status::Cancelled);

        $this->assertStringNotContainsString('data-next-steps', (string) $this->get($this->url($order))->response()->getBody());
    }

    public function testTheDateCountsWorkingDaysFromTheDayOfTheOrder(): void
    {
        $order            = $this->cashOrder();
        $order->placed_at = Time::parse('2026-12-11 10:00:00'); // Friday
        $steps            = new OrderNextSteps($this->config());

        $result = $steps->forOrder($order, Time::parse('2026-12-11 12:00:00'));

        $this->assertNotNull($result);
        $this->assertSame('2026-12-15', $result['date']?->toDateString()); // Tuesday
        $this->assertSame(2, $result['days']);
    }

    public function testAPassedDateIsNotShown(): void
    {
        $order            = $this->cashOrder();
        $order->placed_at = Time::parse('2026-12-01 10:00:00');

        $result = (new OrderNextSteps($this->config()))->forOrder($order, Time::parse('2026-12-11 12:00:00'));

        $this->assertNotNull($result);
        $this->assertNull($result['date']);
    }

    private function config(): Orders
    {
        $config                        = new Orders();
        $config->shipWithinWorkingDays = 2;

        return $config;
    }

    private function cashOrder(): Order
    {
        $order = $this->order();
        $this->db->table('orders')->where('id', $order->id)->update(['payment_method_code' => 'cash_on_delivery']);
        $fresh = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $fresh);

        return $fresh;
    }

    private function paidAt(Order $order, string $at): void
    {
        $this->db->table('order_status_history')->insert([
            'order_id'    => $order->id,
            'field'       => 'payment_status',
            'from_status' => 'pending',
            'to_status'   => 'paid',
            'created_at'  => $at,
        ]);
    }

    private function url(Order $order): string
    {
        return $this->relativeUrl((new OrderLinks())->signedUrl($order));
    }

    private function order(): Order
    {
        return $this->placeOrder([$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => 'jana@example.com']);
    }

    private function paidOrder(): Order
    {
        $order = $this->order();
        $this->db->table('orders')->where('id', $order->id)->update(['payment_status' => 'paid']);

        $fresh = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $fresh);

        return $fresh;
    }
}
