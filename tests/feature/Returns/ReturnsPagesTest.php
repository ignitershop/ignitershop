<?php

declare(strict_types=1);

namespace Tests\Feature\Returns;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Services\OrderLinkRequests;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Complaint;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Libraries\ComplaintPhotos;
use IgniterShop\Returns\Libraries\OrderAccess;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use IgniterShop\Returns\Models\ComplaintModel;
use IgniterShop\Returns\Models\ComplaintPhotoModel;
use IgniterShop\Returns\Models\WithdrawalModel;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Account\AccountFixtures;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Returns\ReturnsFixtures;
use Tests\Support\Shop\FakeUploads;

require_once __DIR__ . '/../../_support/Shop/uploaded_files.php';

/**
 * The customer's withdrawal and complaint pages.
 *
 * @internal
 */
final class ReturnsPagesTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use ReturnsFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();

        // A fresh rate limit for every test
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
    }

    protected function tearDown(): void
    {
        auth()->logout();
        $this->restoreEncryptionKey();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');
        Services::resetSingle('email');

        parent::tearDown();
    }

    public function testTheOrderPageShowsTheWithdrawalButtonAndTheMadeToMeasureNote(): void
    {
        $custom = $this->makeVariant('MTM-1', 5000);
        $this->makeMadeToMeasure($custom);
        $order = $this->moveOrderTo($this->placeOrder([$custom => 1, $this->makeVariant('A-1', 1000) => 1]), Status::Shipped, 2);

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Returns.withdrawal.button'));
        $this->assertStringContainsString('orders/' . $order->public_id . '/withdrawal?expires=', html_entity_decode((string) $result->getBody()));
        $result->assertSee(lang('Returns.complaint.button'));
        $result->assertSee(lang('Returns.withdrawal.madeToMeasure'));
    }

    public function testTheReturnsBoxOffersWithdrawalAsPrimaryAndComplaintAsSecondaryButton(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Shipped, 2);

        $body = (string) $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->getBody();

        $this->assertMatchesRegularExpression('#class="btn btn-primary"[^>]*data-withdrawal-button#', $body);
        $this->assertMatchesRegularExpression('#class="btn btn-secondary"[^>]*data-complaint-link#', $body);
    }

    public function testBeforeShippingWithdrawalIsASecondaryButtonAndThereIsNoComplaintLink(): void
    {
        foreach ([Status::Pending, Status::Processing] as $status) {
            $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-' . $status->value, 1000) => 1]), $status);

            $body = (string) $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->getBody();

            $this->assertMatchesRegularExpression('#class="btn btn-secondary"[^>]*data-withdrawal-button#', $body, $status->value);
            $this->assertDoesNotMatchRegularExpression('#class="btn btn-primary"[^>]*data-withdrawal-button#', $body, $status->value);
            $this->assertStringNotContainsString('data-complaint-link', $body, $status->value);
            $this->assertStringContainsString('data-order-returns', $body, $status->value);
        }
    }

    public function testACancelledOrderOffersNeitherButtonButKeepsTheReturnsCard(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Cancelled);

        $body = (string) $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->getBody();

        $this->assertStringNotContainsString('data-withdrawal-button', $body);
        $this->assertStringNotContainsString('data-complaint-link', $body);
        $this->assertStringContainsString('data-order-returns', $body);
    }

    public function testACompletedOrderOffersBothButtonsAsAfterShipping(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Completed, 2);

        $body = (string) $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->getBody();

        $this->assertMatchesRegularExpression('#class="btn btn-primary"[^>]*data-withdrawal-button#', $body);
        $this->assertStringContainsString('data-complaint-link', $body);
    }

    public function testTheComplaintButtonIsPrimaryWhenWithdrawalIsGone(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Shipped, 30);

        $body = (string) $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->getBody();

        $this->assertStringNotContainsString('data-withdrawal-button', $body);
        $this->assertMatchesRegularExpression('#class="btn btn-primary"[^>]*data-complaint-link#', $body);
    }

    public function testTheButtonIsGoneAfterTheDeadline(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Shipped, 30);

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertDontSee(lang('Returns.withdrawal.button'));
        $result->assertSee((string) strstr(lang('Returns.withdrawal.deadlinePassed'), '{0}', true));
    }

    public function testTheEntryNeedsTheSignature(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $this->expectException(PageNotFoundException::class);
        $this->get('orders/' . $order->public_id . '/withdrawal');
    }

    public function testTheFormNeedsAccess(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $this->expectException(PageNotFoundException::class);
        $this->get('withdrawal/' . $order->public_id);
    }

    public function testAnExpiredEntryLinkShowsTheExpiredPageAndGrantsNothing(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $url   = $this->relativeUrl(OrderAccess::signedUrl('order-withdrawal', $order));

        Time::setTestNow(Time::now()->addDays(91));

        try {
            $entry = $this->get($url);
        } finally {
            Time::setTestNow();
        }

        $entry->assertStatus(410);
        $entry->assertSee(lang('Orders.link.title'));
        $this->assertNull($entry->getRedirectUrl());
        $this->assertFalse((new OrderAccess())->allows($order));
    }

    public function testTheSignedEntryOpensTheFormAndASubmitConfirms(): void
    {
        $custom = $this->makeVariant('MTM-1', 5000);
        $this->makeMadeToMeasure($custom);
        $order = $this->placeOrder([$custom => 1, $this->makeVariant('A-1', 1000) => 2]);

        $entry = $this->get($this->relativeUrl(OrderAccess::signedUrl('order-withdrawal', $order)));
        $entry->assertRedirectTo(url_to('withdrawal-form', $order->public_id));
        $this->withSession();

        $form = $this->get('withdrawal/' . $order->public_id);
        $form->assertOK();
        $form->assertSee(lang('Returns.withdrawal.submit'));
        $form->assertSee('Produkt A-1');
        $form->assertDontSee('Produkt MTM-1');
        $form->assertSee(lang('Returns.withdrawal.madeToMeasure'));
        $form->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id, 'sku' => 'A-1']);
        $result = $this->postForm('withdrawal/' . $order->public_id, [
            'quantities' => [(string) $itemId => '1'],
            'reason'     => 'Nesedí farba',
            'confirm'    => '1',
        ]);

        $withdrawal = model(WithdrawalModel::class, false)->where('order_id', $order->id)->first();
        $this->assertInstanceOf(Withdrawal::class, $withdrawal);
        $result->assertRedirectTo(url_to('withdrawal-sent', $withdrawal->public_id));
        $this->withSession();

        $sent = $this->get('withdrawal/sent/' . $withdrawal->public_id);
        $sent->assertOK();
        $sent->assertSee(lang('Returns.withdrawal.sentTitle'));
        $sent->assertSee('Nesedí farba');
        $sent->assertSee($withdrawal->submitted_at->toLocalizedString(lang('App.formats.dateTimeSeconds')));
    }

    public function testAnInvalidSubmitGoesBackWithErrors(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->grantAccess($order);

        $result = $this->postForm('withdrawal/' . $order->public_id, ['quantities' => [], 'confirm' => '1']);

        $result->assertRedirectTo(url_to('withdrawal-form', $order->public_id));
        $result->assertSessionHas('errors', ['items' => lang('Returns.errors.noItems')]);
        $this->dontSeeInDatabase('withdrawals', ['order_id' => $order->id]);
    }

    public function testTheSentPageNeedsAccessToTheOrder(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->grantAccess($order);
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
        $this->postForm('withdrawal/' . $order->public_id, ['quantities' => [(string) $itemId => '1'], 'confirm' => '1']);
        $withdrawal = model(WithdrawalModel::class, false)->where('order_id', $order->id)->first();
        $this->assertInstanceOf(Withdrawal::class, $withdrawal);

        $this->withSession([]);

        $this->expectException(PageNotFoundException::class);
        $this->get('withdrawal/sent/' . $withdrawal->public_id);
    }

    public function testTheOwnerOpensTheFormWithoutALink(): void
    {
        $user  = $this->makeUser();
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['userId' => (int) $user->id]);

        $this->actingAs($user)->get('withdrawal/' . $order->public_id)->assertOK();
    }

    public function testTheOwnerGetsTheFormsInTheAccountWithAWayBackToTheOrder(): void
    {
        $user  = $this->makeUser();
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1, $this->makeVariant('B-1', 1000) => 2], ['userId' => (int) $user->id]);
        $this->actingAs($user);

        foreach (['withdrawal', 'complaint'] as $kind) {
            $result = $this->get($kind . '/' . $order->public_id);
            $result->assertOK();
            $body = (string) $result->getBody();

            $this->assertMatchesRegularExpression('#<a href="[^"]*account/orders"[^>]*aria-current="page"#', $body, $kind);
            $this->assertStringContainsString('href="' . url_to('account-order', $order->public_id) . '" class="underline underline-offset-4" data-back-to-order', $body, $kind);
        }
    }

    public function testAGuestKeepsTheShopLayoutAndGetsTheSignedOrderLinkBack(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->grantAccess($order);

        foreach (['withdrawal', 'complaint'] as $kind) {
            $result = $this->get($kind . '/' . $order->public_id);
            $result->assertOK();
            $body = html_entity_decode((string) $result->getBody());

            $this->assertStringNotContainsString('<nav aria-label="' . lang('Account.nav.label') . '"', $body, $kind);
            $this->assertStringContainsString('orders/' . $order->public_id . '?expires=', $body, $kind);
            $this->assertStringContainsString('data-back-to-order', $body, $kind);
        }
    }

    public function testTheWithdrawalFormTicksASinglePieceAndCountsSeveral(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1, $this->makeVariant('B-1', 1000) => 2]);
        $this->grantAccess($order);

        $body    = (string) $this->get('withdrawal/' . $order->public_id)->getBody();
        $single  = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id, 'sku' => 'A-1']);
        $several = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id, 'sku' => 'B-1']);

        $this->assertMatchesRegularExpression('#<input type="checkbox"[^>]*name="quantities\[' . $single . '\]"[^>]*checked#', $body);
        $this->assertMatchesRegularExpression('#<input type="number"[^>]*name="quantities\[' . $several . '\]"[^>]*max="2"#', $body);
    }

    public function testTheComplaintFormOffersTheItemsAndResolutionsAsRadioCards(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1, $this->makeVariant('B-1', 1000) => 1]);
        $this->grantAccess($order);

        $body = (string) $this->get('complaint/' . $order->public_id)->getBody();

        $this->assertSame(2, preg_match_all('#<input type="radio" name="order_item_id"#', $body));
        $this->assertStringNotContainsString('<select', $body);
        $this->assertSame(4, preg_match_all('#<input type="radio" name="desired_resolution"#', $body));
        $this->assertStringContainsString(lang('Returns.desiredResolutionHint.refund'), $body);
    }

    public function testTheComplaintFormTakesSeveralPhotos(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->grantAccess($order);
        $body = (string) $this->get('complaint/' . $order->public_id)->getBody();

        $this->assertMatchesRegularExpression('#<input type="file"[^>]*name="photo\[\]"[^>]* multiple#', $body);
        $this->assertStringContainsString(lang('Returns.complaint.photoHint', [config(ReturnsConfig::class)->photoMaxCount]), html_entity_decode($body));
    }

    public function testSeveralPhotosAreSavedAndOneBadFileSavesNothing(): void
    {
        $images = new ImageFixtures();
        $config = config(ReturnsConfig::class);
        $path   = $config->photoPath;

        $config->photoPath = $images->root() . 'complaints/';
        $uploads           = new FakeUploads();

        try {
            $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
            $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
            $this->grantAccess($order);
            $form = ['order_item_id' => (string) $itemId, 'description' => 'Noha je prasknutá.', 'desired_resolution' => 'repair'];

            $uploads->send(['photo' => [$images->jpeg(40, 30, 'a.jpg'), $images->jpeg(30, 20, 'b.jpg')]]);
            $this->postForm('complaint/' . $order->public_id, $form)->assertRedirect();

            $complaint = model(ComplaintModel::class, false)->where('order_id', $order->id)->first();
            $this->assertInstanceOf(Complaint::class, $complaint);
            $photos = model(ComplaintPhotoModel::class, false)->forComplaint($complaint->id);
            $this->assertCount(2, $photos);

            foreach ($photos as $photo) {
                $this->assertNotNull((new ComplaintPhotos($config))->file($photo->path));
            }

            // One file that is not a picture: an error, and no file or row is left
            $before = db_connect()->table('complaints')->countAllResults();
            $files  = glob($config->photoPath . '*/*') ?: [];
            $uploads->send(['photo' => [$images->jpeg(40, 30, 'c.jpg'), $uploads->file('<?php echo 1;', 'jpg')]]);
            $bad = $this->postForm('complaint/' . $order->public_id, $form);

            $bad->assertRedirectTo(url_to('complaint-form', $order->public_id));
            $this->assertSame($before, db_connect()->table('complaints')->countAllResults());
            $this->assertSame($files, glob($config->photoPath . '*/*') ?: []);

            // More files than the limit
            $config->photoMaxCount = 1;
            $uploads->send(['photo' => [$images->jpeg(40, 30, 'd.jpg'), $images->jpeg(40, 30, 'e.jpg')]]);
            $this->postForm('complaint/' . $order->public_id, $form)->assertRedirectTo(url_to('complaint-form', $order->public_id));
            $this->assertSame($before, db_connect()->table('complaints')->countAllResults());
        } finally {
            $config->photoPath     = $path;
            $config->photoMaxCount = (new ReturnsConfig())->photoMaxCount;
            $uploads->cleanUp();
            $images->cleanUp();
        }
    }

    public function testAnEmptyPhotoSlotAndTheLegacySingleFieldAreHandled(): void
    {
        $images = new ImageFixtures();
        $config = config(ReturnsConfig::class);
        $path   = $config->photoPath;

        $config->photoPath = $images->root() . 'complaints/';
        $uploads           = new FakeUploads();

        try {
            $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
            $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
            $this->grantAccess($order);
            $form = ['order_item_id' => (string) $itemId, 'description' => 'Noha je prasknutá.', 'desired_resolution' => 'repair'];

            // What a browser sends for photo[] when nothing was chosen
            $uploads->sendRaw(['photo' => ['name' => [''], 'type' => [''], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE], 'size' => [0]]]);
            $this->postForm('complaint/' . $order->public_id, $form)->assertRedirect();

            $first = model(ComplaintModel::class, false)->where('order_id', $order->id)->first();
            $this->assertInstanceOf(Complaint::class, $first);
            $this->assertNull($first->photo_path);
            $this->assertSame([], model(ComplaintPhotoModel::class, false)->forComplaint($first->id));

            // An older form (or an override) that still posts one plain `photo`
            $uploads->send(['photo' => $images->jpeg(40, 30, 'legacy.jpg')]);
            $this->postForm('complaint/' . $order->public_id, $form)->assertRedirect();

            $second = model(ComplaintModel::class, false)->where('order_id', $order->id)->orderBy('id', 'DESC')->first();
            $this->assertInstanceOf(Complaint::class, $second);
            $this->assertNotSame($first->id, $second->id);
            $this->assertCount(1, model(ComplaintPhotoModel::class, false)->forComplaint($second->id));
        } finally {
            $config->photoPath = $path;
            $uploads->cleanUp();
            $images->cleanUp();
        }
    }

    public function testTheSentPagesLinkBackToTheOrder(): void
    {
        $user  = $this->makeUser();
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['userId' => (int) $user->id]);
        $this->actingAs($user);
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);

        $this->postForm('withdrawal/' . $order->public_id, ['quantities' => [(string) $itemId => '1'], 'confirm' => '1']);
        $this->postForm('complaint/' . $order->public_id, ['order_item_id' => (string) $itemId, 'description' => 'Noha je prasknutá.', 'desired_resolution' => 'repair']);
        $withdrawal = model(WithdrawalModel::class, false)->where('order_id', $order->id)->first();
        $complaint  = model(ComplaintModel::class, false)->where('order_id', $order->id)->first();
        $this->assertInstanceOf(Withdrawal::class, $withdrawal);
        $this->assertInstanceOf(Complaint::class, $complaint);

        foreach (['withdrawal/sent/' . $withdrawal->public_id, 'complaint/sent/' . $complaint->public_id] as $uri) {
            $result = $this->get($uri);
            $result->assertOK();
            $body = (string) $result->getBody();

            $this->assertStringContainsString('href="' . url_to('account-order', $order->public_id) . '" class="btn btn-primary" data-back-to-order', $body, $uri);
            $this->assertMatchesRegularExpression('#<a href="[^"]*account/orders"[^>]*aria-current="page"#', $body, $uri);
        }
    }

    public function testASignedInNonOwnerKeepsTheShopLayoutAndASignedBackLink(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['userId' => (int) $this->makeUser()->id]);
        $this->grantAccess($order);

        $result = $this->actingAs($this->makeUser())->get('withdrawal/' . $order->public_id);

        $result->assertOK();
        $body = html_entity_decode((string) $result->getBody());
        $this->assertStringNotContainsString('<nav aria-label="' . lang('Account.nav.label') . '"', $body);
        $this->assertStringContainsString('orders/' . $order->public_id . '?expires=', $body);
    }

    public function testAnUntickedSinglePieceIsLeftOutAndATickedOneIsWithdrawn(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1, $this->makeVariant('B-1', 1000) => 1]);
        $this->grantAccess($order);
        $kept = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id, 'sku' => 'A-1']);
        $sent = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id, 'sku' => 'B-1']);

        $this->postForm('withdrawal/' . $order->public_id, ['quantities_sent' => '1', 'quantities' => [(string) $sent => '1'], 'confirm' => '1']);

        $withdrawal = model(WithdrawalModel::class, false)->where('order_id', $order->id)->first();
        $this->assertInstanceOf(Withdrawal::class, $withdrawal);
        $this->assertSame([$sent], array_column($withdrawal->items, 'order_item_id'));
        $this->assertNotContains($kept, array_column($withdrawal->items, 'order_item_id'));
    }

    public function testTheFormAfterAnErrorKeepsUntickedPiecesUnticked(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->grantAccess($order);

        $first = $this->get('withdrawal/' . $order->public_id);
        $this->assertMatchesRegularExpression('#name="quantities_sent" value="1"#', (string) $first->getBody());
        $this->assertMatchesRegularExpression('#<input type="checkbox"[^>]*name="quantities\[\d+\]"[^>]*checked#', (string) $first->getBody());

        // Nothing ticked and no confirmation: the form comes back with an error
        $this->postForm('withdrawal/' . $order->public_id, ['quantities_sent' => '1'])->assertRedirectTo(url_to('withdrawal-form', $order->public_id));
        $this->withSession();

        $again = (string) $this->get('withdrawal/' . $order->public_id)->getBody();

        $this->assertMatchesRegularExpression('#<input type="checkbox"[^>]*name="quantities\[\d+\]"#', $again);
        $this->assertDoesNotMatchRegularExpression('#<input type="checkbox"[^>]*name="quantities\[\d+\]"[^>]*checked#', $again);
    }

    public function testTheAccountOrderListHasTheWithdrawalButton(): void
    {
        $user   = $this->makeCustomerUser('jana@example.com');
        $open   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['userId' => (int) $user->id, 'email' => 'jana@example.com']);
        $closed = $this->moveOrderTo($this->placeOrder([$this->makeVariant('B-1', 1000) => 1], ['userId' => (int) $user->id, 'email' => 'jana@example.com']), Status::Shipped, 30);

        $list = $this->actingAs($user)->get('account/orders');

        $list->assertOK();
        $list->assertSee($open->number);
        $list->assertSee($closed->number);
        $body = html_entity_decode((string) $list->getBody());
        $this->assertStringContainsString('withdrawal/' . $open->public_id, $body);
        $this->assertStringNotContainsString('withdrawal/' . $closed->public_id, $body);
    }

    public function testTheLookupEmailsTheLinkAndGrantsNothing(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $this->get('withdrawal')->assertOK();

        $result = $this->postForm('withdrawal', ['number' => $order->number, 'email' => 'JANA@example.com']);
        $result->assertRedirectTo(url_to('withdrawal'));
        $result->assertSessionHas('message', lang('Returns.linkSent'));
        $result->assertSessionMissing(OrderAccess::SESSION_KEY);
        $this->assertSame([['kind' => 'withdrawal', 'id' => $order->id, 'mail' => ReturnsMailer::ACCESS]], $this->queuedJobs(ReturnsMailer::JOB));

        $this->withSession();
        $this->expectException(PageNotFoundException::class);
        $this->get('withdrawal/' . $order->public_id);
    }

    public function testTheLookupMailsAnOrderOnlyOnceInTheCooldown(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        for ($i = 0; $i < 3; $i++) {
            $result = $this->postForm('withdrawal', ['number' => $order->number, 'email' => 'jana@example.com']);
            $result->assertRedirectTo(url_to('withdrawal'));
            $result->assertSessionHas('message', lang('Returns.linkSent'));
        }

        $this->assertSame([['kind' => 'withdrawal', 'id' => $order->id, 'mail' => ReturnsMailer::ACCESS]], $this->queuedJobs(ReturnsMailer::JOB));

        // The other form has its own link and its own cooldown
        $this->postForm('complaint', ['number' => $order->number, 'email' => 'jana@example.com'])->assertRedirectTo(url_to('complaint'));
        $this->assertCount(2, $this->queuedJobs(ReturnsMailer::JOB));
    }

    public function testTheLookupCooldownIsSeparateFromTheExpiredLinkResend(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $this->postForm('withdrawal', ['number' => $order->number, 'email' => 'jana@example.com'])->assertRedirectTo(url_to('withdrawal'));
        $this->assertCount(1, $this->queuedJobs(ReturnsMailer::JOB));

        $requests = new OrderLinkRequests();
        $this->assertFalse($requests->orderAllowed($order, 'withdrawal'));
        // The expired order link can still be resent once, then waits too
        $this->assertTrue($requests->orderAllowed($order));
        $this->assertFalse($requests->orderAllowed($order));

        // And a resent link does not use up the complaint lookup
        $this->postForm('complaint', ['number' => $order->number, 'email' => 'jana@example.com'])->assertRedirectTo(url_to('complaint'));
        $this->assertCount(2, $this->queuedJobs(ReturnsMailer::JOB));
    }

    public function testTheLookupAnswersTheSameWhenNothingMatches(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        foreach ([[$order->number, 'someone@example.com'], ['2026999999', 'jana@example.com']] as [$number, $email]) {
            $result = $this->postForm('complaint', ['number' => $number, 'email' => $email]);

            $result->assertRedirectTo(url_to('complaint'));
            $result->assertSessionHas('message', lang('Returns.linkSent'));
            $result->assertSessionMissing('errors');
            $result->assertSessionMissing(OrderAccess::SESSION_KEY);
        }

        $this->assertSame([], $this->queuedJobs(ReturnsMailer::JOB));
    }

    public function testTheLookupStillRejectsMalformedInput(): void
    {
        $result = $this->postForm('complaint', ['number' => 'abc', 'email' => 'not-an-email']);

        $result->assertRedirectTo(url_to('complaint'));
        $result->assertSessionHas('errors');
        $this->assertSame([], $this->queuedJobs(ReturnsMailer::JOB));
    }

    public function testTheLookupTakesTheOwnerStraightToTheForm(): void
    {
        $user  = $this->makeCustomerUser('jana@example.com');
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['userId' => (int) $user->id, 'email' => 'jana@example.com']);
        $this->actingAs($user);

        $result = $this->postForm('withdrawal', ['number' => $order->number, 'email' => 'jana@example.com']);

        $result->assertRedirectTo(url_to('withdrawal-form', $order->public_id));
        $this->assertSame([], $this->queuedJobs(ReturnsMailer::JOB));
    }

    public function testTheAccessMailCarriesTheSignedEntryLink(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $email = new MockEmail(config(Email::class));
        Services::injectMock('email', $email);

        (new ReturnsMailer())->send('complaint', $order->id, ReturnsMailer::ACCESS);

        $this->assertSame([$order->email], (array) $email->archive['recipients']);
        $this->assertSame(lang('Returns.mail.access.complaint.subject', [$order->number]), $email->archive['subject'] ?? null);
        $body = html_entity_decode((string) ($email->archive['body'] ?? ''));
        $this->assertStringContainsString('orders/' . $order->public_id . '/complaint?', $body);
        $this->assertStringContainsString('signature=', $body);
        $this->assertStringContainsString(lang('Returns.mail.access.complaint.action'), $body);

        preg_match('/href="([^"]*orders\/' . $order->public_id . '\/complaint[^"]*)"/', $body, $match);
        $this->assertArrayHasKey(1, $match);
        $this->get($this->relativeUrl($match[1]))->assertRedirectTo(url_to('complaint-form', $order->public_id));
    }

    public function testTheLookupIsRateLimited(): void
    {
        $limit = config(ReturnsConfig::class)->attemptsPerMinute;

        for ($i = 0; $i < $limit; $i++) {
            $this->postForm('complaint', ['number' => '2026000999', 'email' => 'a@example.com'])->assertRedirect();
        }

        $this->postForm('complaint', ['number' => '2026000999', 'email' => 'a@example.com'])->assertStatus(429);
    }

    public function testAComplaintFromTheOrderPage(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $this->get($this->relativeUrl(OrderAccess::signedUrl('order-complaint', $order)))
            ->assertRedirectTo(url_to('complaint-form', $order->public_id));
        $this->withSession();

        $form = $this->get('complaint/' . $order->public_id);
        $form->assertOK();
        $form->assertSee(lang('Returns.complaint.submit'));
        $this->assertStringContainsString('enctype="multipart/form-data"', (string) $form->getBody());

        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
        $result = $this->postForm('complaint/' . $order->public_id, [
            'order_item_id'      => (string) $itemId,
            'description'        => 'Noha je prasknutá.',
            'desired_resolution' => 'repair',
        ]);

        $complaint = model(ComplaintModel::class, false)->where('order_id', $order->id)->first();
        $this->assertInstanceOf(Complaint::class, $complaint);
        $result->assertRedirectTo(url_to('complaint-sent', $complaint->public_id));
        $this->withSession();

        $sent = $this->get('complaint/sent/' . $complaint->public_id);
        $sent->assertOK();
        $sent->assertSee($complaint->number);
        $sent->assertSee($complaint->due_at->toLocalizedString(lang('App.formats.date')));
    }

    public function testTheComplaintSentPageNeedsAccessToTheOrder(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->grantAccess($order);
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
        $this->postForm('complaint/' . $order->public_id, [
            'order_item_id'      => (string) $itemId,
            'description'        => 'Noha je prasknutá.',
            'desired_resolution' => 'repair',
        ]);
        $complaint = model(ComplaintModel::class, false)->where('order_id', $order->id)->first();
        $this->assertInstanceOf(Complaint::class, $complaint);

        $this->withSession([]);

        $this->expectException(PageNotFoundException::class);
        $this->get('complaint/sent/' . $complaint->public_id);
    }

    public function testTheFooterLinksTheForms(): void
    {
        $result = $this->get('withdrawal');

        $result->assertSee(lang('Pages.footer.withdrawal'));
        $result->assertSee(lang('Pages.footer.complaint'));
    }

    private function grantAccess(Order $order): void
    {
        $this->withSession([OrderAccess::SESSION_KEY => [(string) $order->id => time() + 600]]);
    }

    /**
     * Posts a form with the CSRF token it would carry, keeping the session
     * of the previous request.
     *
     * @param array<string, mixed> $data
     */
    private function postForm(string $uri, array $data): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        // The security service reads the session token when it is created.
        Services::resetSingle('security');

        $response = $this->withSession([...$this->session, $tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
        $this->withSession();

        return $response;
    }
}
