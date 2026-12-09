<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Data\TimelineEntry;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Libraries\OrderContactForm;
use IgniterShop\Orders\Libraries\OrderTimeline;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderContact;
use IgniterShop\Orders\Services\OrderNotes;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;

/**
 * Notes, the timeline, contact edits and bulk status changes.
 *
 * @internal
 */
final class OrderManagementTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testAddsAndDeletesOwnNotesWithAudit(): void
    {
        $order = $this->order();
        $staff = (int) $this->makeUser()->id;
        $other = (int) $this->makeUser()->id;
        $notes = new OrderNotes();

        $note = $notes->add($order, $staff, "  Call before delivery\r\nafter 5 pm  ");

        $this->assertSame("Call before delivery\nafter 5 pm", $note->body);
        $this->seeInDatabase('order_notes', ['id' => $note->id, 'order_id' => $order->id, 'user_id' => $staff, 'type' => 'note']);
        $this->seeInDatabase('audit_logs', ['action' => 'order.note', 'subject_type' => 'order', 'subject_id' => $order->id, 'user_id' => $staff]);

        try {
            $notes->delete($order, $note->id, $other);
            $this->fail('Someone else deleted the note.');
        } catch (OrderException $e) {
            $this->assertArrayHasKey('note', $e->getErrors());
        }

        $notes->delete($order, $note->id, $staff);
        $this->dontSeeInDatabase('order_notes', ['id' => $note->id]);
        $this->seeInDatabase('audit_logs', ['action' => 'order.noteDeleted', 'subject_id' => $order->id]);
    }

    public function testRefusesEmptyAndTooLongNotes(): void
    {
        $order = $this->order();
        $notes = new OrderNotes();

        foreach (['   ', str_repeat('a', 2001)] as $body) {
            try {
                $notes->add($order, null, $body);
                $this->fail('The note was saved.');
            } catch (OrderException $e) {
                $this->assertArrayHasKey('body', $e->getErrors());
            }
        }

        $this->dontSeeInDatabase('order_notes', ['order_id' => $order->id]);
    }

    public function testANoteOfAnotherOrderCannotBeDeletedThroughThisOne(): void
    {
        $order = $this->order();
        $other = $this->order();
        $staff = (int) $this->makeUser()->id;
        $note  = (new OrderNotes())->add($other, $staff, 'Fragile');

        $this->expectException(OrderException::class);

        (new OrderNotes())->delete($order, $note->id, $staff);
    }

    public function testEditsContactDetailsAndRecordsTheChange(): void
    {
        $order = $this->order();
        $staff = (int) $this->makeUser()->id;
        $input = OrderContactForm::normalise([
            ...OrderContactForm::values($order),
            'email'           => 'NEW@example.com',
            'shipping_street' => 'Nová 5',
        ]);

        $changed = (new OrderContact())->update($order, $input, $staff);

        $this->assertSame(['email', 'shipping_address'], $changed);
        $order = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $order);
        $this->assertSame('new@example.com', $order->email);
        $this->assertSame('Nová 5', $order->shipping_address['street'] ?? null);
        $this->assertSame('Main Street 1', $order->billing_address['street']);
        $this->seeInDatabase('order_notes', ['order_id' => $order->id, 'type' => 'contact', 'body' => 'email,shipping_address', 'user_id' => $staff]);

        $log = db_connect()->table('audit_logs')->where('action', 'order.contact')->where('subject_id', $order->id)->get()->getRowArray();
        $this->assertIsArray($log);
        $this->assertStringContainsString('shipping_address.street', (string) $log['changes']);
        $this->assertStringNotContainsString('Nová 5', (string) $log['changes']);
    }

    public function testSavingTheSameValuesChangesNothing(): void
    {
        $order = $this->order();

        $this->assertSame([], (new OrderContact())->update($order, OrderContactForm::normalise(OrderContactForm::values($order)), null));
        $this->dontSeeInDatabase('order_notes', ['order_id' => $order->id]);
    }

    public function testAShippedOrderCannotBeEdited(): void
    {
        $order = $this->order();
        $order = (new OrderStatus())->change($order, Status::Processing);
        $order = (new OrderStatus())->change($order, Status::Shipped);

        $this->expectException(OrderException::class);

        (new OrderContact())->update($order, OrderContactForm::normalise(OrderContactForm::values($order)), null);
    }

    public function testChangesManyAndSkipsWhatMayNotChange(): void
    {
        $pending    = $this->order();
        $processing = (new OrderStatus())->change($this->order(), Status::Processing);
        $cancelled  = (new OrderStatus())->cancel($this->order());

        $result = (new OrderStatus())->changeMany([$pending->id, $processing->id, $cancelled->id, 999_999], Status::Processing);

        $this->assertSame(['changed' => 1, 'skipped' => 3], $result);
        $this->seeInDatabase('orders', ['id' => $pending->id, 'status' => 'processing']);
        $this->seeInDatabase('orders', ['id' => $cancelled->id, 'status' => 'cancelled']);
    }

    public function testTimelineMergesEventsNewestFirst(): void
    {
        Time::setTestNow('2026-11-20 10:00:00');
        $order = $this->order();
        $staff = (int) $this->makeUser()->id;

        Time::setTestNow('2026-11-20 11:00:00');
        $order = (new OrderStatus())->change($order, Status::Processing, $staff, 'Packing');

        Time::setTestNow('2026-11-20 12:00:00');
        $note = (new OrderNotes())->add($order, $staff, 'Gift wrap');

        Time::setTestNow('2026-11-20 13:00:00');
        (new OrderContact())->update($order, OrderContactForm::normalise([...OrderContactForm::values($order), 'phone' => '+1 202 555 0111']), $staff);

        $timeline = (new OrderTimeline())->build($order, $staff);
        $types    = array_map(static fn (TimelineEntry $entry): string => $entry->type, $timeline);

        $this->assertSame([TimelineEntry::TYPE_CONTACT, TimelineEntry::TYPE_NOTE, TimelineEntry::TYPE_STATUS, TimelineEntry::TYPE_STATUS], $types);
        $this->assertSame('Gift wrap', $timeline[1]->detail);
        $this->assertSame($note->id, $timeline[1]->noteId);
        $this->assertTrue($timeline[1]->deletable);
        $this->assertSame('Packing', $timeline[2]->detail);
        $this->assertSame(lang('Orders.timeline.placed'), $timeline[3]->title);
        $this->assertStringContainsString(lang('Orders.fields.phone'), $timeline[0]->title);

        $other = (new OrderTimeline())->build($order, (int) $this->makeUser()->id);
        $this->assertFalse($other[1]->deletable);
    }

    private function order(): Order
    {
        static $sku = 0;
        $sku++;

        return $this->placeOrder([$this->makeVariant('M-' . $sku . '-' . bin2hex(random_bytes(4)), 1000) => 1]);
    }
}
