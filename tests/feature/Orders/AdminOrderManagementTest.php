<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Core\Libraries\CountryNames;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Libraries\OrderContactForm;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Services\OrderNotes;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Locale;

/**
 * Notes, timeline, packing slips, pick list, bulk status changes and the
 * contact edit in the admin.
 *
 * @internal
 */
final class AdminOrderManagementTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    public function testCustomersAndStaffWithoutThePermissionAreDenied(): void
    {
        $order = $this->order();
        $staff = $this->makeUser();
        $staff->addPermission('admin.access');

        foreach ([$this->userInGroup('customer'), $staff] as $user) {
            $this->postAs($user, 'admin/orders/' . $order->id . '/notes', ['body' => 'Hi'])->assertRedirect();
            $this->postAs($user, 'admin/orders/bulk-status', ['order_ids' => [(string) $order->id], 'bulk_status' => 'processing'])->assertRedirect();
            $this->postAs($user, 'admin/orders/' . $order->id . '/contact', [...OrderContactForm::values($order), 'email' => 'x@example.com'])->assertRedirect();
            $this->actingAs($user)->get('admin/orders/print/packing-slips?order_ids[]=' . $order->id)->assertRedirect();
            $this->actingAs($user)->get('admin/orders/print/pick-list?order_ids[]=' . $order->id)->assertRedirect();
        }

        $this->dontSeeInDatabase('order_notes', ['order_id' => $order->id]);
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending', 'email' => 'jana@example.com']);
    }

    public function testDetailShowsTimelinePrintLinkAndContactForm(): void
    {
        $order = $this->order();
        (new OrderNotes())->add($order, null, 'Leave at the door');

        $result = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);

        $result->assertOK();
        $result->assertSee('id="order-timeline"');
        $result->assertSee('Leave at the door');
        $result->assertSee(lang('Orders.timeline.placed'));
        $result->assertSee('data-packing-slip');
        $result->assertSee('hx-boost="false"');
        $result->assertSee('data-contact-form');
    }

    public function testNotesStayOffTheCustomerOrderPage(): void
    {
        $order = $this->order();
        (new OrderNotes())->add($order, null, 'Customer is difficult');

        $this->useSigningKey();

        try {
            $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));
        } finally {
            $this->restoreSigningKey();
        }

        $result->assertOK();
        $result->assertSee($order->number);
        $result->assertDontSee('Customer is difficult');
    }

    public function testAddsANoteThroughHtmxAndDeletesIt(): void
    {
        $order = $this->order();
        $admin = $this->admin();

        $result = $this->htmxPost($admin, 'admin/orders/' . $order->id . '/notes', ['body' => 'Fragile, pack twice']);

        $result->assertOK();
        $result->assertSee('id="order-timeline"');
        $result->assertSee('Fragile, pack twice');
        $result->assertSee(lang('Orders.notes.added'));
        $result->assertSee('hx-swap-oob');
        $note = db_connect()->table('order_notes')->where('order_id', $order->id)->get()->getRowArray();
        $this->assertIsArray($note);
        $this->assertSame((int) $admin->id, (int) $note['user_id']);

        $deleted = $this->htmxPost($admin, 'admin/orders/' . $order->id . '/notes/' . $note['id'] . '/delete');
        $deleted->assertOK();
        $deleted->assertSee(lang('Orders.notes.deleted'));
        $this->dontSeeInDatabase('order_notes', ['id' => $note['id']]);
    }

    public function testRefusesAnEmptyNoteAndSomeoneElsesNote(): void
    {
        $order = $this->order();
        $note  = (new OrderNotes())->add($order, (int) $this->admin()->id, 'Mine');

        $empty = $this->htmxPost($this->admin(), 'admin/orders/' . $order->id . '/notes', ['body' => '  ']);
        $empty->assertOK();
        $empty->assertSee('is-invalid');

        $this->htmxPost($this->admin(), 'admin/orders/' . $order->id . '/notes/' . $note->id . '/delete')->assertSee(lang('Orders.notes.notYours'));
        $this->seeInDatabase('order_notes', ['id' => $note->id]);

        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/notes', ['body' => ''])
            ->assertRedirectTo(url_to('admin-order-show', $order->id));
    }

    public function testPrintsPackingSlipsWithSellerAndItems(): void
    {
        (new SellerSettings())->save(['companyName' => 'Demo Shop Ltd', 'street' => 'Demo 1', 'city' => 'Demo City', 'zip' => '12345', 'countryCode' => 'SK']);
        $first  = $this->order();
        $second = $this->order('peter@example.com');

        $result = $this->actingAs($this->admin())->get('admin/orders/print/packing-slips?order_ids[]=' . $first->id . '&order_ids[]=' . $second->id);

        $result->assertOK();
        $result->assertSee('data-packing-slip="' . $first->number . '"');
        $result->assertSee('data-packing-slip="' . $second->number . '"');
        $result->assertSee('Demo Shop Ltd');
        $result->assertSee('Main Street 1');
        $country = CountryNames::name('SK', service('request')->getLocale());
        $result->assertSee($country);

        if (class_exists(Locale::class)) {
            $this->assertNotSame('SK', $country);
            // The bare code is not printed as a line of its own, neither for the seller nor for the recipient
            $this->assertDoesNotMatchRegularExpression('/^\s*SK\s*$/m', strip_tags(str_replace('<br>', "\n", (string) $result->getBody())));
        }

        $result->assertSee('print.css');
        $result->assertDontSee('admin-toasts');
    }

    public function testPrintsAPickListAddedUpBySku(): void
    {
        $variant = $this->makeVariant('PICK-1', 1000);
        $first   = $this->placeOrder([$variant => 2]);
        $second  = $this->placeOrder([$variant => 3]);

        $result = $this->actingAs($this->admin())->get('admin/orders/print/pick-list?order_ids[]=' . $first->id . '&order_ids[]=' . $second->id);

        $result->assertOK();
        $result->assertSee('data-pick-sku="PICK-1"');
        $this->assertMatchesRegularExpression('/data-pick-quantity>5</', (string) $result->getBody());
    }

    public function testPrintWithoutOrdersGoesBackToTheList(): void
    {
        $this->actingAs($this->admin())->get('admin/orders/print/pick-list')->assertRedirectTo(url_to('admin-orders'));
        $this->actingAs($this->admin())->get('admin/orders/print/packing-slips?order_ids[]=abc')->assertRedirectTo(url_to('admin-orders'));
    }

    public function testBulkStatusChangeReportsChangedAndSkipped(): void
    {
        $pending   = $this->order();
        $cancelled = (new OrderStatus())->cancel($this->order());

        $result = $this->htmxPost($this->admin(), 'admin/orders/bulk-status', [
            'order_ids'   => [(string) $pending->id, (string) $cancelled->id],
            'bulk_status' => 'processing',
        ]);

        $result->assertOK();
        $result->assertSee($pending->number);
        $result->assertSee(lang('Orders.bulk.statusChanged', [1, 1]));
        $this->seeInDatabase('orders', ['id' => $pending->id, 'status' => 'processing']);
        $this->seeInDatabase('orders', ['id' => $cancelled->id, 'status' => 'cancelled']);
    }

    public function testBulkStatusChangeValidatesInput(): void
    {
        $order = $this->order();

        $this->htmxPost($this->admin(), 'admin/orders/bulk-status', ['order_ids' => [(string) $order->id], 'bulk_status' => 'teleported'])
            ->assertSee(lang('Orders.bulk.invalid'));
        $this->postAs($this->admin(), 'admin/orders/bulk-status', ['bulk_status' => 'processing'])
            ->assertRedirectTo(url_to('admin-orders'));
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function testBulkPaymentMarksPaidAndSkipsTheOthers(): void
    {
        $pending  = $this->order();
        $paid     = (new OrderStatus())->markPaid($this->order('peter@example.com'));
        $refunded = (new OrderStatus())->changePayment((new OrderStatus())->markPaid($this->order('eva@example.com')), PaymentStatus::Refunded);

        $result = $this->htmxPost($this->admin(), 'admin/orders/bulk-payment', [
            'order_ids' => [(string) $pending->id, (string) $paid->id, (string) $refunded->id],
        ]);

        $result->assertOK();
        $result->assertSee($pending->number);
        $result->assertSee(lang('Orders.bulk.paymentChanged', [1, 2]));
        $this->seeInDatabase('orders', ['id' => $pending->id, 'payment_status' => 'paid']);
        $this->seeInDatabase('orders', ['id' => $refunded->id, 'payment_status' => 'refunded']);
        $this->seeInDatabase('order_status_history', ['order_id' => $pending->id, 'field' => 'payment_status', 'to_status' => 'paid']);
    }

    public function testBulkPaymentNeedsOrdersAndThePermission(): void
    {
        $order = $this->order();
        $staff = $this->makeUser();
        $staff->addPermission('admin.access');

        $this->postAs($staff, 'admin/orders/bulk-payment', ['order_ids' => [(string) $order->id]])->assertRedirect();
        $this->htmxPost($this->admin(), 'admin/orders/bulk-payment', [])->assertSee(lang('Orders.bulk.invalid'));
        $this->postAs($this->admin(), 'admin/orders/bulk-payment', ['order_ids' => ['abc']])
            ->assertRedirectTo(url_to('admin-orders'));
        $this->seeInDatabase('orders', ['id' => $order->id, 'payment_status' => 'pending']);
    }

    public function testListHasQuickFiltersAndBulkBar(): void
    {
        $pending    = $this->order();
        $processing = (new OrderStatus())->change($this->order('peter@example.com'), Status::Processing);

        $result = $this->actingAs($this->admin())->get('admin/orders?status=processing');

        $result->assertOK();
        $result->assertSee('data-quick-filters');
        $result->assertSee(lang('Orders.quick.toShip'));
        $result->assertSee('x-data="orderBulk"');
        $result->assertSee('name="order_ids[]"');
        $result->assertSee($processing->number);
        $result->assertDontSee($pending->number);
    }

    public function testEditsContactDetails(): void
    {
        $order = $this->order();

        $result = $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/contact', [
            ...OrderContactForm::values($order),
            'email'          => 'Novy@Example.com',
            'billing_street' => 'Nová 7',
        ]);

        $result->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->seeInDatabase('orders', ['id' => $order->id, 'email' => 'novy@example.com']);
        $this->seeInDatabase('order_notes', ['order_id' => $order->id, 'type' => 'contact']);
        $this->seeInDatabase('audit_logs', ['action' => 'order.contact', 'subject_id' => $order->id]);
    }

    public function testContactEditIsValidatedLikeCheckout(): void
    {
        $order = $this->order();

        $result = $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/contact', [
            ...OrderContactForm::values($order),
            'email'       => 'not-an-email',
            'billing_zip' => '!',
        ]);

        $result->assertRedirectTo(url_to('admin-order-show', $order->id));
        $errors = session()->getFlashdata('errors');
        $this->assertIsArray($errors);
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('billing_zip', $errors);
        $this->seeInDatabase('orders', ['id' => $order->id, 'email' => 'jana@example.com']);
    }

    public function testContactErrorsStayInTheFormAndOtherErrorsBecomeAToast(): void
    {
        $order = $this->order();

        // The contact form marks its own field: once, and no toast
        $result = $this->actingAs($this->admin())->withSession(['errors' => ['email' => 'Zlý e-mail']])->get('admin/orders/' . $order->id);
        $body   = (string) $result->response()->getBody();
        $this->assertSame(1, substr_count($body, 'Zlý e-mail'));
        $this->assertStringContainsString('is-invalid', $body);
        $this->assertDoesNotMatchRegularExpression('#class="toast show border-danger".*?Zlý e-mail#s', $body);

        // An error no form on the page shows is a toast
        $result = $this->actingAs($this->admin())->withSession(['errors' => ['amount' => 'Zlá suma']])->get('admin/orders/' . $order->id);
        $this->assertMatchesRegularExpression('#class="toast show border-danger".*?Zlá suma#s', (string) $result->response()->getBody());
    }

    public function testShippedOrderContactCannotBeEdited(): void
    {
        $order = (new OrderStatus())->change($this->order(), Status::Processing);
        $order = (new OrderStatus())->change($order, Status::Shipped);

        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/contact', [...OrderContactForm::values($order), 'email' => 'x@example.com'])
            ->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->seeInDatabase('orders', ['id' => $order->id, 'email' => 'jana@example.com']);
        $this->actingAs($this->admin())->get('admin/orders/' . $order->id)->assertDontSee('data-contact-form');
    }

    /**
     * An htmx (not boosted) POST with a valid CSRF token.
     *
     * @param array<string, mixed> $data
     */
    private function htmxPost(User $user, string $uri, array $data = []): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');

        $result = $this->actingAs($user)
            ->withSession([$tokenName => $hash])
            ->withHeaders(['HX-Request' => 'true'])
            ->post($uri, [...$data, $tokenName => $hash]);

        // The headers would stay for the next request of the test.
        $this->withHeaders();

        return $result;
    }

    private function order(string $email = 'jana@example.com'): Order
    {
        static $sku = 0;
        $sku++;

        return $this->placeOrder([$this->makeVariant('F-' . $sku . '-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => $email]);
    }
}
