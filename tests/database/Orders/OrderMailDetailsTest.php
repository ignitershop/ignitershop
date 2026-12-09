<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use IgniterShop\Core\Config\Slots;
use IgniterShop\Orders\Config\Orders;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Libraries\OrderMailer;
use IgniterShop\Orders\Libraries\OrderProgress;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Orders\FakeItemLineCell;

/**
 * Item pictures, order steps and the item line slot in order e-mails.
 *
 * @internal
 */
final class OrderMailDetailsTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();
    }

    public function testWithNoSettingsTheConfirmationHasNoPicturesAndNoSteps(): void
    {
        $order = $this->placeOrder([$this->variantWithImage('A-1') => 1]);

        $html = (new OrderMailer())->render($order, OrderMailer::CONFIRMATION);

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('data-order-progress', $html);
        $this->assertStringNotContainsString('data-fake-line', $html);
    }

    public function testAnItemRowShowsTheVariantsPicture(): void
    {
        $plain = $this->makeVariant('PLAIN', 1000);
        $own   = $this->variantWithImage('OWN');
        $order = $this->placeOrder([$own => 1, $plain => 1]);

        $html = $this->withConfig(['mailItemImages' => true, 'mailItemImageWidth' => 48], static fn (): string => (new OrderMailer())->render($order, OrderMailer::CONFIRMATION));

        $this->assertSame(1, substr_count($html, '<img'), 'only the item with a picture gets one');
        $this->assertMatchesRegularExpression('#<img src="https&\#x3A;&\#x2F;&\#x2F;[^"]+&\#x2F;own\.jpg-\d+\.jpg" width="48" alt="" style="display: block; width: 48px;#', $html);
    }

    public function testTheStepsFollowTheOrder(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $steps = $this->withConfig(['mailProgress' => true], function () use ($order): array {
            $found            = [];
            $found['pending'] = $this->states($order);

            $order               = (new OrderStatus())->change($order, Status::Processing);
            $found['processing'] = $this->states($order);

            $order            = (new OrderStatus())->change($order, Status::Shipped);
            $found['shipped'] = $this->states($order);

            return $found;
        });

        $this->assertSame(['received' => 'current', 'paid' => 'todo', 'processing' => 'todo', 'shipped' => 'todo'], $steps['pending']);
        $this->assertSame(['received' => 'done', 'paid' => 'todo', 'processing' => 'current', 'shipped' => 'todo'], $steps['processing']);
        $this->assertSame(['received' => 'done', 'paid' => 'todo', 'processing' => 'done', 'shipped' => 'current'], $steps['shipped']);
    }

    public function testPaidIsADoneStepAndCancelledHasNoSteps(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->db->table('orders')->where('id', $order->id)->update(['payment_status' => 'paid']);
        $order = model(OrderModel::class, false)->find($order->id);

        $steps = $this->withConfig(['mailProgress' => true], fn (): array => $this->states($order));
        $this->assertSame('current', $steps['paid']);
        $this->assertSame('done', $steps['received']);

        $order = (new OrderStatus())->change($order, Status::Cancelled);
        $html  = $this->withConfig(['mailProgress' => true], static fn (): string => (new OrderMailer())->render($order, OrderMailer::CANCELLED));
        $this->assertStringNotContainsString('data-order-progress', $html);
    }

    public function testTheStepsAreInTheConfirmationAndTheShippedEmail(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        foreach ([OrderMailer::CONFIRMATION, OrderMailer::SHIPPED] as $mail) {
            $html = $this->withConfig(['mailProgress' => true], static fn (): string => (new OrderMailer())->render($order, $mail));

            $this->assertStringContainsString('data-order-progress', $html, $mail);
            $this->assertStringContainsString(lang('Orders.mail.progress.shipped', [], $order->locale), $html, $mail);
        }
    }

    public function testTheStepsAreInTheCustomersLanguage(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['locale' => Locales::second()]);

        $html = $this->withConfig(['mailProgress' => true], static fn (): string => (new OrderMailer())->render($order, OrderMailer::CONFIRMATION));

        $this->assertStringContainsString(lang('Orders.mail.progress.received', [], Locales::second()), $html);
    }

    public function testAnAddOnAddsALineToItsItemRow(): void
    {
        $engraved = $this->makeVariant('ENGRAVED', 1000);
        $plain    = $this->makeVariant('PLAIN', 1000);
        $order    = $this->placeOrder([$engraved => 1, $plain => 1]);

        $slots = config(Slots::class);
        $kept  = $slots->cells;

        $slots->cells[] = ['slot' => 'orders.mail.item', 'cell' => FakeItemLineCell::class . '::line', 'order' => 10];

        try {
            $html = (new OrderMailer())->render($order, OrderMailer::CONFIRMATION);
        } finally {
            $slots->cells = $kept;
        }

        $this->assertSame(1, substr_count($html, 'data-fake-line'));
        $this->assertStringContainsString('Engraving: Jane for ' . $order->number, $html);
    }

    /**
     * @return array<string, string>
     */
    private function states(object $order): array
    {
        $states = [];

        foreach ((new OrderProgress())->steps($order, Locales::default()) as $step) {
            $states[$step['key']] = $step['state'];
        }

        return $states;
    }

    private function variantWithImage(string $sku): int
    {
        $variantId = $this->makeVariant($sku, 1000);
        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $variantId]);
        $now       = date('Y-m-d H:i:s');

        $this->db->table('product_images')->insert([
            'product_id' => $productId, 'variant_id' => null, 'path' => strtolower($sku) . '.jpg', 'width' => 1600, 'height' => 1200,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return $variantId;
    }

    /**
     * @template T
     *
     * @param array<string, mixed> $values Config\Orders properties
     * @param callable(): T        $run
     *
     * @return T
     */
    private function withConfig(array $values, callable $run): mixed
    {
        $config = config(Orders::class);
        $before = [];

        foreach ($values as $property => $value) {
            $before[$property]   = $config->{$property};
            $config->{$property} = $value;
        }

        try {
            return $run();
        } finally {
            foreach ($before as $property => $value) {
                $config->{$property} = $value;
            }
        }
    }
}
