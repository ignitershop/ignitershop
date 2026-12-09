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

    public function testAnItemRowShowsTheVariantsOwnPictureBeforeTheGeneralOne(): void
    {
        $plain = $this->makeVariant('PLAIN', 1000);
        $own   = $this->variantWithImage('OWN');
        // The product's general picture comes first, the variant's own one after it
        $this->addImage($this->productOf($own), null, 'own-general.jpg', 0);
        $this->addImage($this->productOf($own), $own, 'own-variant.jpg', 1);
        $order = $this->placeOrder([$own => 1, $plain => 1]);

        $html = $this->withConfig(['mailItemImages' => true, 'mailItemImageWidth' => 48], static fn (): string => (new OrderMailer())->render($order, OrderMailer::CONFIRMATION));

        $this->assertSame(1, substr_count($html, '<img'), 'only the item with a picture gets one');
        $this->assertMatchesRegularExpression('#<img src="https&\#x3A;&\#x2F;&\#x2F;[^"]+&\#x2F;own-variant\.jpg-\d+\.jpg" width="48" alt="" style="display: block; width: 48px;#', $html);
    }

    public function testTheGeneralPictureIsUsedWhenTheVariantHasNone(): void
    {
        $variant = $this->variantWithImage('GEN');
        $order   = $this->placeOrder([$variant => 1]);

        $html = $this->withConfig(['mailItemImages' => true], static fn (): string => (new OrderMailer())->render($order, OrderMailer::CONFIRMATION));

        $this->assertStringContainsString('gen.jpg-', $html);
    }

    public function testAnotherVariantsPictureIsNotShown(): void
    {
        $variant = $this->makeVariant('MINE', 1000);
        // A second variant of the same product, with a picture of its own (a colour) as the product's only picture
        $row = $this->db->table('product_variants')->where('id', $variant)->get()->getRowArray();
        unset($row['id']);
        $row['sku'] = 'OTHER';
        $this->db->table('product_variants')->insert($row);
        $other = (int) $this->db->insertID();
        $this->assertSame($this->productOf($variant), $this->productOf($other));
        $this->addImage($this->productOf($variant), $other, 'other-colour.jpg', 0);
        $order = $this->placeOrder([$variant => 1]);

        $html = $this->withConfig(['mailItemImages' => true], static fn (): string => (new OrderMailer())->render($order, OrderMailer::CONFIRMATION));

        $this->assertStringNotContainsString('<img', $html);
    }

    public function testADeletedVariantStillGetsItsPicture(): void
    {
        $variant = $this->variantWithImage('GONE');
        $order   = $this->placeOrder([$variant => 1]);
        $this->db->table('product_variants')->where('id', $variant)->update(['deleted_at' => date('Y-m-d H:i:s')]);

        $html = $this->withConfig(['mailItemImages' => true], static fn (): string => (new OrderMailer())->render($order, OrderMailer::CONFIRMATION));

        $this->assertStringContainsString('gone.jpg-', $html);
    }

    public function testARefundedOrderStillHasItsPaidStep(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->db->table('orders')->where('id', $order->id)->update(['payment_status' => 'refunded']);
        $order = model(OrderModel::class, false)->find($order->id);

        $states = $this->withConfig(['mailProgress' => true], fn (): array => $this->states($order));

        $this->assertSame('current', $states['paid']);
        $this->assertSame('done', $states['received']);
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

        $processing = (new OrderStatus())->change($order, Status::Processing);
        $later      = $this->withConfig(['mailProgress' => true], fn (): array => $this->states($processing));
        $this->assertSame(['received' => 'done', 'paid' => 'done', 'processing' => 'current', 'shipped' => 'todo'], $later);

        $order = (new OrderStatus())->change($processing, Status::Cancelled);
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

    public function testTheProcessingEmailShowsTheStepsWithProcessingCurrent(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $order = (new OrderStatus())->change($order, Status::Processing);

        $on  = $this->withConfig(['mailProgress' => true], static fn (): string => (new OrderMailer())->render($order, OrderMailer::PROCESSING));
        $off = (new OrderMailer())->render($order, OrderMailer::PROCESSING);

        $this->assertStringContainsString('data-order-progress', $on);
        $this->assertMatchesRegularExpression('/data-step="processing"[^>]*data-state="current"|data-state="current"[^>]*data-step="processing"/', $on);
        $this->assertStringNotContainsString('data-order-progress', $off);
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

    /**
     * A variant whose product has one general picture, named after the SKU.
     */
    private function variantWithImage(string $sku): int
    {
        $variantId = $this->makeVariant($sku, 1000);
        $this->addImage($this->productOf($variantId), null, strtolower($sku) . '.jpg', 0);

        return $variantId;
    }

    private function productOf(int $variantId): int
    {
        return (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $variantId]);
    }

    private function addImage(int $productId, ?int $variantId, string $path, int $position): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('product_images')->insert([
            'product_id' => $productId, 'variant_id' => $variantId, 'path' => $path, 'width' => 1600, 'height' => 1200,
            'position'   => $position, 'created_at' => $now, 'updated_at' => $now,
        ]);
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
