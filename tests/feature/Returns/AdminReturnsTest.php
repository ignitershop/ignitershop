<?php

declare(strict_types=1);

namespace Tests\Feature\Returns;

use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Complaint;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use IgniterShop\Returns\Models\ComplaintPhotoModel;
use IgniterShop\Returns\Services\ComplaintService;
use IgniterShop\Returns\Services\WithdrawalService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\SampleIban;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * Admin screens of withdrawals and complaints, and the tracking on the
 * admin order detail.
 *
 * @internal
 */
final class AdminReturnsTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReturnsFixtures;

    private ImageFixtures $images;
    private string $photoPath;
    private string $iban;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();
        $this->iban = SampleIban::generate();

        $this->images                           = new ImageFixtures();
        $this->photoPath                        = config(ReturnsConfig::class)->photoPath;
        config(ReturnsConfig::class)->photoPath = $this->images->root() . 'complaints/';
    }

    protected function tearDown(): void
    {
        config(ReturnsConfig::class)->photoPath = $this->photoPath;
        $this->images->cleanUp();
        $this->restoreEncryptionKey();

        parent::tearDown();
    }

    public function testGuestsAndCustomersAreKeptOut(): void
    {
        $withdrawal = $this->withdrawal();

        $guest = $this->get('admin/withdrawals');
        $guest->assertRedirect();
        $this->assertStringContainsString('login', $guest->getRedirectUrl() ?? '');

        $customer = $this->userInGroup('customer');
        $this->actingAs($customer)->get('admin/complaints')->assertRedirect();

        $staff = $this->makeUser();
        $staff->addPermission('admin.access');
        $this->actingAs($staff)->get('admin/withdrawals/' . $withdrawal->id)->assertRedirect();

        $this->postAs($staff, 'admin/withdrawals/' . $withdrawal->id . '/status', ['status' => 'goods_received'])->assertRedirect();
        $this->seeInDatabase('withdrawals', ['id' => $withdrawal->id, 'status' => 'received']);
    }

    public function testTheListsAndDetails(): void
    {
        $withdrawal = $this->withdrawal();
        $complaint  = $this->complaint();
        $admin      = $this->admin();

        $list = $this->actingAs($admin)->get('admin/withdrawals');
        $list->assertOK();
        $list->assertSee('Jana Nováková');
        $list->assertSee(lang('Returns.withdrawalStatus.received'));

        $detail = $this->actingAs($admin)->get('admin/withdrawals/' . $withdrawal->id);
        $detail->assertOK();
        $detail->assertSee($this->iban);
        $detail->assertSee('Too small');
        // The whole order was withdrawn: the delivery cost is its own line.
        $this->assertStringContainsString('data-shipping-refund', (string) $detail->getBody());
        $detail->assertSee(lang('Returns.fields.refundTotal'));

        $complaints = $this->actingAs($admin)->get('admin/complaints?q=' . $complaint->number);
        $complaints->assertOK();
        $complaints->assertSee($complaint->number);

        $complaintDetail = $this->actingAs($admin)->get('admin/complaints/' . $complaint->id);
        $complaintDetail->assertOK();
        $complaintDetail->assertSee('The leg is cracked.');
        $this->assertSame(2, substr_count((string) $complaintDetail->getBody(), 'data-complaint-photo'));

        $photos = model(ComplaintPhotoModel::class, false)->forComplaint($complaint->id);
        $this->assertCount(2, $photos);

        foreach (['admin/complaints/' . $complaint->id . '/photo', ...array_map(static fn ($photo): string => 'admin/complaints/' . $complaint->id . '/photos/' . $photo->id, $photos)] as $uri) {
            $photo = $this->actingAs($admin)->get($uri);
            $photo->assertOK();
            $photo->assertHeader('Content-Type', 'image/jpeg');
            $photo->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        // Another complaint's photo is not reachable through this one
        $other = $this->complaint();
        $this->expectException(PageNotFoundException::class);
        $this->actingAs($admin)->get('admin/complaints/' . $other->id . '/photos/' . $photos[0]->id);
    }

    public function testAComplaintWithOnlyTheOldColumnStillShowsItsPhoto(): void
    {
        $complaint = $this->complaint();
        $admin     = $this->admin();

        // Submitted by the code from before the migration: no row, only photo_path
        $path = (string) $complaint->photo_path;
        db_connect()->table('complaint_photos')->where('complaint_id', $complaint->id)->delete();

        $detail = $this->actingAs($admin)->get('admin/complaints/' . $complaint->id);
        $detail->assertOK();
        $this->assertSame(1, substr_count((string) $detail->getBody(), 'data-complaint-photo'));
        $detail->assertSee('admin/complaints/' . $complaint->id . '/photo"');

        $photo = $this->actingAs($admin)->get('admin/complaints/' . $complaint->id . '/photo');
        $photo->assertOK();
        $photo->assertHeader('Content-Type', 'image/jpeg');
        $this->assertNotSame('', $path);
    }

    public function testAnInlineStatusChangeAnswersWithTheList(): void
    {
        $withdrawal = $this->withdrawal();

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->postAs($this->admin(), 'admin/withdrawals/' . $withdrawal->id . '/status', ['status' => 'goods_received', 'list_status' => '', 'list_page' => '1']);

        $result->assertOK();
        $result->assertSeeElement('#withdrawals-table');
        $result->assertDontSeeElement('aside.navbar-vertical');
        $result->assertSee(lang('Returns.admin.statusChanged'));
        $this->seeInDatabase('withdrawals', ['id' => $withdrawal->id, 'status' => 'goods_received']);

        $mails = array_map(static fn (array $data): string => (string) $data['mail'], $this->queuedJobs(ReturnsMailer::JOB));
        $this->assertSame(['received', 'status'], $mails);

        $this->seeInDatabase('audit_logs', ['action' => 'withdrawal.status', 'subject_type' => 'withdrawal', 'subject_id' => $withdrawal->id]);
    }

    public function testAnInlineErrorStaysInTheList(): void
    {
        $complaint = $this->complaint();

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->postAs($this->admin(), 'admin/complaints/' . $complaint->id . '/status', ['status' => 'resolved', 'resolution' => '']);

        $result->assertOK();
        $result->assertSeeElement('#complaints-table');
        $result->assertSee(lang('Returns.errors.resolutionRequired'));
        $this->seeInDatabase('complaints', ['id' => $complaint->id, 'status' => 'received']);
    }

    public function testAComplaintIsResolvedFromTheDetail(): void
    {
        $complaint = $this->complaint();

        $result = $this->postAs($this->admin(), 'admin/complaints/' . $complaint->id . '/status', ['status' => 'resolved', 'resolution' => 'Opravené.']);

        $result->assertRedirectTo(url_to('admin-complaint-show', $complaint->id));
        $this->seeInDatabase('complaints', ['id' => $complaint->id, 'status' => 'resolved', 'resolution' => 'Opravené.']);
        $this->seeInDatabase('audit_logs', ['action' => 'complaint.status', 'subject_id' => $complaint->id]);
    }

    public function testTheOrderDetailLinksReturnsAndSavesTrackingWhenShipping(): void
    {
        $withdrawal = $this->withdrawal();
        $order      = $this->orderOf($withdrawal->order_id);
        $order      = (new OrderStatus())->change($order, Status::Processing);
        $admin      = $this->admin();

        $detail = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $detail->assertOK();
        $detail->assertSee(lang('Returns.order.title'));
        $detail->assertSeeElement('input[name=tracking_number]');

        $result = $this->postAs($admin, 'admin/orders/' . $order->id . '/status', ['status' => 'shipped', 'tracking_number' => 'Z123', 'tracking_url' => 'https://carrier.example.com/Z123']);
        $result->assertRedirect();
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'shipped', 'tracking_number' => 'Z123', 'tracking_url' => 'https://carrier.example.com/Z123']);

        $edit = $this->postAs($admin, 'admin/orders/' . $order->id . '/tracking', ['tracking_number' => 'Z999', 'tracking_url' => '']);
        $edit->assertRedirect();
        $this->seeInDatabase('orders', ['id' => $order->id, 'tracking_number' => 'Z999', 'tracking_url' => null]);
    }

    private function withdrawal(): Withdrawal
    {
        $order  = (new OrderStatus())->markPaid($this->placeOrder([$this->makeVariant('W-' . bin2hex(random_bytes(3)), 1000) => 1]));
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);

        return (new WithdrawalService())->submit($order, [$itemId => 1], 'Too small', $this->iban, true, '203.0.113.7', Locales::default());
    }

    private function complaint(): Complaint
    {
        $order  = $this->placeOrder([$this->makeVariant('C-' . bin2hex(random_bytes(3)), 1000) => 1]);
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);

        return (new ComplaintService())->submit($order, $itemId, 'The leg is cracked.', 'repair', [$this->images->jpeg(400, 300), $this->images->jpeg(300, 200, 'second.jpg')], null, Locales::default());
    }

    private function orderOf(int $orderId): Order
    {
        $order = model(OrderModel::class, false)->find($orderId);
        $this->assertInstanceOf(Order::class, $order);

        return $order;
    }
}
