<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use BackedEnum;
use Closure;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentTransactionModel;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Payments\Data\GatewayNotification;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Exceptions\GatewayException;
use IgniterShop\Payments\Exceptions\NotificationRejectedException;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Payments\FakeGateway;
use IgniterShop\Testing\Payments\FakeGatewayApi;
use IgniterShop\Testing\Payments\OnlineGatewayFixtures;
use Throwable;

/**
 * Orders paid through an online gateway (IgniterShop\Testing\Payments\FakeGateway).
 *
 * @internal
 */
final class OnlinePaymentsTest extends DatabaseTestCase
{
    use CartFixtures;
    use OnlineGatewayFixtures;
    use OrderFixtures;

    private const string RETURN_URL = 'https://shop.example/payments/return/x';

    /**
     * Commits its rows: the lock is seen from a second connection.
     */
    protected array $testsWithoutTransaction = ['testTheOrderStaysLockedWhileThePaymentIsCreated'];

    private OnlinePayments $payments;

    /**
     * @var list<string> payment status changes seen through the event
     */
    private array $paidEvents = [];

    /**
     * @var list<int> refunds seen through the event
     */
    private array $refundEvents = [];

    /**
     * @var Closure(mixed...): void
     */
    private Closure $paymentListener;

    /**
     * @var Closure(mixed...): void
     */
    private Closure $refundListener;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->enableOnlineGateway();
        $this->payments = new OnlinePayments();

        $this->paymentListener = function (mixed ...$arguments): void {
            $to                 = $arguments[2] ?? null;
            $this->paidEvents[] = $to instanceof BackedEnum ? (string) $to->value : '';
        };
        $this->refundListener = function (mixed ...$arguments): void {
            $refund = $arguments[1] ?? null;

            if ($refund instanceof PaymentTransaction) {
                $this->refundEvents[] = $refund->amount;
            }
        };

        Events::on('order.paymentStatusChanged', $this->paymentListener);
        Events::on('order.refunded', $this->refundListener);
    }

    protected function tearDown(): void
    {
        Events::removeListener('order.paymentStatusChanged', $this->paymentListener);
        Events::removeListener('order.refunded', $this->refundListener);
        $this->forgetOnlineGateway();

        parent::tearDown();
    }

    public function testTheOnlineMethodIsOfferedOnlyWithCredentials(): void
    {
        $this->assertInstanceOf(PaymentOption::class, (new PaymentService())->find('online'));

        // Without its credentials the gateway is not configured
        FakeGateway::$api = null;
        $this->assertNull((new PaymentService())->find('online'));
    }

    public function testBeginCreatesAGatewayPaymentAndRecordsIt(): void
    {
        $order = $this->onlineOrder();
        $this->assertSame([], $this->gateway->requests, 'Placing the order makes no gateway request.');
        $this->assertTrue($this->payments->canPay($order));

        $this->gatewayCreates();
        $url = $this->payments->begin($order, self::RETURN_URL);

        $this->assertSame($this->gatewayUrl(), $url);
        $json = $this->gateway->lastData();
        $this->assertSame($order->total_gross, $json['price']);
        $this->assertSame($order->number, $json['refId']);
        $this->assertSame(self::RETURN_URL, $json['url_paid']);
        $this->seeInDatabase('payment_transactions', [
            'order_id'    => $order->id,
            'type'        => 'payment',
            'external_id' => $this->transId,
            'reference'   => $order->number,
            'amount'      => $order->total_gross,
            'currency'    => 'EUR',
            'status'      => 'pending',
        ]);
    }

    public function testBeginAgainResumesAPendingPaymentInsteadOfCreatingAnother(): void
    {
        $order = $this->onlineOrder();
        $this->gatewayCreates();
        $first = $this->payments->begin($order, self::RETURN_URL);

        $this->gatewayReports($order, 'PENDING');
        $this->assertSame($first, $this->payments->begin($order, self::RETURN_URL));
        $this->seeNumRecords(1, 'payment_transactions', ['order_id' => $order->id]);
    }

    public function testACancelledPaymentCanBeRetriedWithANewOne(): void
    {
        $order = $this->onlineOrder();
        $this->gatewayCreates();
        $this->payments->begin($order, self::RETURN_URL);

        $this->gatewayReports($order, 'CANCELLED');
        $this->gatewayCreates('ZZ99-YY88-XX77');
        $url = $this->payments->begin($order, self::RETURN_URL);

        $this->assertStringEndsWith('ZZ99-YY88-XX77', (string) $url);
        $this->seeInDatabase('payment_transactions', ['external_id' => $this->transId, 'status' => 'cancelled']);
        $this->seeInDatabase('payment_transactions', ['external_id' => 'ZZ99-YY88-XX77', 'status' => 'pending']);
        $this->assertSame('pending', $this->reload($order)->payment_status);
    }

    public function testTheOrderStaysLockedWhileThePaymentIsCreated(): void
    {
        $order  = $this->onlineOrder();
        $locked = null;

        // While the gateway creates the payment, a concurrent begin() on
        // another connection must not get at the order row.
        $this->gateway = new class (static function () use ($order, &$locked): void {
            $other = db_connect('tests', false);

            try {
                $other->query('SELECT id FROM ' . $other->prefixTable('orders') . ' WHERE id = ? FOR UPDATE NOWAIT', [$order->id]);
                $locked = false;
            } catch (Throwable) {
                $locked = true;
            } finally {
                $other->close();
            }
        }) extends FakeGatewayApi {
            /**
             * @param Closure(): void $onCreate
             */
            public function __construct(private readonly Closure $onCreate)
            {
                parent::__construct();
            }

            public function call(string $action, array $data): array
            {
                if ($action === 'create') {
                    ($this->onCreate)();
                }

                return parent::call($action, $data);
            }
        };
        FakeGateway::$api = $this->gateway;
        $this->gatewayCreates();

        $this->payments->begin($order, self::RETURN_URL);

        $this->assertTrue($locked);
        $this->seeNumRecords(1, 'payment_transactions', ['order_id' => $order->id]);
    }

    public function testAnOrderInAnotherCurrencyThanTheGatewaysIsRefused(): void
    {
        $order = $this->onlineOrder();
        db_connect()->table('orders')->where('id', $order->id)->update(['currency' => 'CZK']);

        try {
            $this->payments->begin($this->reload($order), self::RETURN_URL);
            $this->fail('No exception');
        } catch (GatewayException) {
            $this->assertSame([], $this->gateway->requests);
            $this->seeNumRecords(0, 'payment_transactions', ['order_id' => $order->id]);
        }
    }

    public function testAPaymentInAnotherCurrencyThanTheOrdersChangesNothing(): void
    {
        $order = $this->startedOrder();
        db_connect()->table('orders')->where('id', $order->id)->update(['currency' => 'CZK']);

        $this->gatewayReports($order, 'PAID');
        $transaction = $this->payments->handleNotification('online', $this->push());

        $this->assertInstanceOf(PaymentTransaction::class, $transaction);
        $this->assertSame('pending', $transaction->status);
        $this->assertNotNull($transaction->error);
        $this->assertSame('pending', $this->reload($order)->payment_status);
    }

    public function testAVerifiedNotificationMarksTheOrderPaidOnce(): void
    {
        $order = $this->startedOrder();

        $this->gatewayReports($order, 'PAID');
        $transaction = $this->payments->handleNotification('online', $this->push());

        $this->assertInstanceOf(PaymentTransaction::class, $transaction);
        $this->assertSame('paid', $transaction->status);
        $this->assertInstanceOf(Time::class, $transaction->paid_at);
        $this->assertSame('CARD', $transaction->method);
        $this->assertSame('paid', $this->reload($order)->payment_status);
        $this->assertSame(['paid'], $this->paidEvents);
        $this->seeInDatabase('payments', ['order_id' => $order->id, 'type' => 'payment', 'status' => 'paid']);

        // Replays: no status request is even needed, nothing changes.
        $before = count($this->gateway->requests);
        $this->payments->handleNotification('online', $this->push());
        $this->payments->handleNotification('online', $this->push());

        $this->assertCount($before, $this->gateway->requests);
        $this->assertSame(['paid'], $this->paidEvents);
        $this->seeNumRecords(1, 'order_status_history', ['order_id' => $order->id, 'field' => 'payment_status']);
    }

    public function testTheNotificationItselfIsNeverTrusted(): void
    {
        $order = $this->startedOrder();

        // The push says PAID, the gateway says PENDING: the gateway wins.
        $this->gatewayReports($order, 'PENDING');
        $this->payments->handleNotification('online', $this->push());

        $this->assertSame('pending', $this->reload($order)->payment_status);
        $this->assertSame([], $this->paidEvents);
    }

    public function testRejectedNotificationsChangeNothing(): void
    {
        $order = $this->startedOrder();

        foreach ([
            new GatewayNotification('203.0.113.9', $this->notification()),
            new GatewayNotification('192.0.2.10', $this->notification(['secret' => 'wrong'])),
        ] as $notification) {
            try {
                $this->payments->handleNotification('online', $notification);
                $this->fail('Expected the notification to be rejected.');
            } catch (NotificationRejectedException) {
            }
        }

        $this->assertCount(1, $this->gateway->requests, 'Only the create request; no status was fetched.');
        $this->assertSame('pending', $this->reload($order)->payment_status);
        $this->seeInDatabase('payment_transactions', ['order_id' => $order->id, 'status' => 'pending']);

        $this->expectException(NotificationRejectedException::class);
        $this->payments->handleNotification('bank_transfer', $this->push());
    }

    public function testAMismatchingAmountCurrencyOrReferenceChangesNothing(): void
    {
        $order = $this->startedOrder();

        foreach ([['price' => '1'], ['curr' => 'CZK'], ['refId' => '9999999999']] as $overrides) {
            $this->gatewayReports($order, 'PAID', $overrides);
            $transaction = $this->payments->handleNotification('online', $this->push());

            $this->assertInstanceOf(PaymentTransaction::class, $transaction);
            $this->assertSame('pending', $transaction->status);
            $this->assertNotNull($transaction->error);
        }

        $this->assertSame('pending', $this->reload($order)->payment_status);
        $this->assertSame([], $this->paidEvents);
    }

    public function testAnUnknownTransactionIsIgnored(): void
    {
        $this->assertNull($this->payments->handleNotification('online', $this->push()));
        $this->assertSame([], $this->gateway->requests);
    }

    public function testAStatusThatCannotBeFetchedIsAGatewayError(): void
    {
        $this->startedOrder();
        $this->gateway->failWith('timeout');

        $this->expectException(GatewayException::class);
        $this->payments->handleNotification('online', $this->push());
    }

    public function testAPaidOrderCannotBeStartedAgain(): void
    {
        $order = $this->paidOrder();

        $this->assertFalse($this->payments->canPay($order));
        $this->expectException(OrderException::class);
        $this->payments->begin($order, self::RETURN_URL);
    }

    public function testAPartialRefundIsRecordedAndTheRestRefundsTheOrder(): void
    {
        $order   = $this->paidOrder();
        $payment = $this->payments->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);
        $user = $this->makeUser();

        $this->gatewayRefunds();
        $refund = $this->payments->refund($order, $payment, 500, (int) $user->id, 'Discount for a complaint');

        $this->assertSame('refunded', $refund->status);
        $this->assertSame(500, $refund->amount);
        $this->assertSame($payment->id, $refund->parent_id);
        $this->assertSame((int) $user->id, $refund->user_id);
        $this->assertSame(['transId' => $this->transId, 'amount' => 500, 'refId' => $order->number], $this->gateway->lastData());
        $this->assertSame('paid', $this->reload($order)->payment_status, 'A partial refund leaves the order paid.');
        $this->assertSame($order->total_gross - 500, $this->payments->refundable($payment));

        $this->gatewayRefunds();
        $rest = $this->payments->refund($order, $payment, null, (int) $user->id);

        $this->assertSame($order->total_gross - 500, $rest->amount);
        $this->assertSame('refunded', $this->reload($order)->payment_status);
        $this->assertSame(0, $this->payments->refundable($payment));
        $this->assertSame([500, $order->total_gross - 500], $this->refundEvents);
        $this->seeInDatabase('audit_logs', ['action' => 'order.refund', 'subject_id' => $order->id, 'user_id' => $user->id]);
    }

    public function testRefusesARefundAboveWhatIsLeft(): void
    {
        $order   = $this->paidOrder();
        $payment = $this->payments->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        try {
            $this->payments->refund($order, $payment, $order->total_gross + 1, null);
            $this->fail('Expected an OrderException.');
        } catch (OrderException $e) {
            $this->assertArrayHasKey('amount', $e->getErrors());
        }

        $this->seeNumRecords(0, 'payment_transactions', ['order_id' => $order->id, 'type' => 'refund']);
    }

    public function testARefundTheGatewayRefusesIsRecordedAsFailed(): void
    {
        $order   = $this->paidOrder();
        $payment = $this->payments->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        $this->gatewayRefunds(false);

        try {
            $this->payments->refund($order, $payment, 100, null);
            $this->fail('Expected an OrderException.');
        } catch (OrderException) {
        }

        $this->seeInDatabase('payment_transactions', ['order_id' => $order->id, 'type' => 'refund', 'status' => 'failed', 'amount' => 100]);
        $this->assertSame($order->total_gross, $this->payments->refundable($payment), 'A failed refund does not count.');
        $this->assertSame([], $this->refundEvents);
    }

    public function testARefundWithAnUnknownResultStaysPendingAndKeepsTheAmountReserved(): void
    {
        $order   = $this->paidOrder();
        $payment = $this->payments->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        $this->gatewayRefundTimesOut();

        try {
            $this->payments->refund($order, $payment, 100, null);
            $this->fail('Expected an OrderException.');
        } catch (OrderException $e) {
            $this->assertSame(['amount' => lang('Orders.refund.unknown')], $e->getErrors());
        }

        $refund = $this->refundRow($order);
        $this->assertSame('pending', $refund->status);
        $this->assertNotNull($refund->error);
        $this->assertTrue($refund->isUnsettledRefund());
        $this->assertSame($order->total_gross - 100, $this->payments->refundable($payment), 'The amount stays reserved.');
        $this->assertSame([], $this->refundEvents);

        // A retry of everything cannot refund the reserved amount twice.
        $requests = count($this->gateway->requests);

        try {
            $this->payments->refund($order, $payment, $order->total_gross, null);
            $this->fail('Expected an OrderException.');
        } catch (OrderException $e) {
            $this->assertArrayHasKey('amount', $e->getErrors());
        }

        $this->assertCount($requests, $this->gateway->requests);
    }

    public function testAnUnknownRefundSettledAsRefundedCountsLikeAnyRefund(): void
    {
        $order   = $this->paidOrder();
        $payment = $this->payments->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);
        $user = $this->makeUser();

        $this->gatewayRefundTimesOut();

        try {
            $this->payments->refund($order, $payment, null, (int) $user->id);
        } catch (OrderException) {
        }

        $refund = $this->payments->resolveRefund($order, $this->refundRow($order), true, (int) $user->id);

        $this->assertSame('refunded', $refund->status);
        $this->assertInstanceOf(Time::class, $refund->refunded_at);
        $this->assertSame(0, $this->payments->refundable($payment));
        $this->assertSame('refunded', $this->reload($order)->payment_status);
        $this->assertSame([$order->total_gross], $this->refundEvents);
        $this->seeInDatabase('audit_logs', ['action' => 'order.refundResolved', 'subject_id' => $order->id, 'user_id' => $user->id]);
    }

    public function testAnUnknownRefundSettledAsFailedFreesTheAmountOnce(): void
    {
        $order   = $this->paidOrder();
        $payment = $this->payments->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        $this->gatewayRefundTimesOut();

        try {
            $this->payments->refund($order, $payment, 100, null);
        } catch (OrderException) {
        }

        $refund = $this->refundRow($order);
        $this->assertSame('failed', $this->payments->resolveRefund($order, $refund, false, null)->status);
        $this->assertSame($order->total_gross, $this->payments->refundable($payment));
        $this->assertSame('paid', $this->reload($order)->payment_status);
        $this->assertSame([], $this->refundEvents);

        $this->expectException(OrderException::class);
        $this->payments->resolveRefund($order, $refund, true, null);
    }

    public function testARefundStillWaitingForTheGatewayCannotBeSettled(): void
    {
        $order   = $this->paidOrder();
        $payment = $this->payments->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        $this->db->table('payment_transactions')->insert([
            'order_id'            => $order->id,
            'type'                => 'refund',
            'parent_id'           => $payment->id,
            'payment_method_code' => $payment->payment_method_code,
            'driver'              => $payment->driver,
            'reference'           => $payment->reference,
            'amount'              => 100,
            'currency'            => $payment->currency,
            'status'              => 'pending',
            'created_at'          => Time::now()->toDateTimeString(),
            'updated_at'          => Time::now()->toDateTimeString(),
        ]);
        $refund = $this->refundRow($order);
        $this->assertFalse($refund->isUnsettledRefund());

        $this->expectException(OrderException::class);
        $this->payments->resolveRefund($order, $refund, false, null);
    }

    public function testAnOrderPaidOtherwiseHasNothingToRefundOnline(): void
    {
        $order = $this->placeOrder([$this->makeVariant('B-1', 1000) => 1]);
        $order = (new OrderStatus())->markPaid($order);

        $this->assertFalse($this->payments->isOnline($order));
        $this->assertNull($this->payments->primaryPayment($order));
    }

    private function onlineOrder(): Order
    {
        return $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['paymentMethodCode' => 'online']);
    }

    private function startedOrder(): Order
    {
        $order = $this->onlineOrder();
        $this->gatewayCreates();
        $this->payments->begin($order, self::RETURN_URL);

        return $order;
    }

    private function paidOrder(): Order
    {
        $order = $this->startedOrder();
        $this->gatewayReports($order, 'PAID');
        $this->payments->handleNotification('online', $this->push());

        return $this->reload($order);
    }

    private function push(): GatewayNotification
    {
        return new GatewayNotification('192.0.2.10', $this->notification(), 'application/json');
    }

    private function refundRow(Order $order): PaymentTransaction
    {
        $refund = model(PaymentTransactionModel::class, false)->where('order_id', $order->id)->where('type', 'refund')->orderBy('id', 'DESC')->first();
        $this->assertInstanceOf(PaymentTransaction::class, $refund);

        return $refund;
    }

    private function reload(Order $order): Order
    {
        $order = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $order);

        return $order;
    }
}
