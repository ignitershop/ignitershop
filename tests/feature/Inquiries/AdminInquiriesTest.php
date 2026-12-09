<?php

declare(strict_types=1);

namespace Tests\Feature\Inquiries;

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Enums\InquiryStatus;
use IgniterShop\Inquiries\Libraries\InquiryMailer;
use IgniterShop\Inquiries\Libraries\InquiryPhotos;
use IgniterShop\Inquiries\Services\InquiryRequests;
use IgniterShop\Inquiries\Services\InquiryService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Inquiries\InquiryFixtures;
use IgniterShop\Testing\Inquiries\SampleInquiryType;
use IgniterShop\Testing\Locales;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * Admin screens of requests: list, detail, quoting,
 * declining and the photos.
 *
 * @internal
 */
final class AdminInquiriesTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use InquiryFixtures;
    use ReturnsFixtures;

    private ImageFixtures $images;
    private string $photoPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();

        $this->images                             = new ImageFixtures();
        $this->photoPath                          = config(InquiriesConfig::class)->photoPath;
        config(InquiriesConfig::class)->photoPath = $this->images->root() . 'inquiries/';
    }

    protected function tearDown(): void
    {
        config(InquiriesConfig::class)->photoPath = $this->photoPath;
        $this->images->cleanUp();
        $this->restoreEncryptionKey();

        parent::tearDown();
    }

    public function testGuestsCustomersAndStaffWithoutOrdersAreKeptOut(): void
    {
        $inquiry = $this->submitInquiry();

        $guest = $this->get('admin/inquiries');
        $guest->assertRedirect();
        $this->assertStringContainsString('login', $guest->getRedirectUrl() ?? '');

        $this->actingAs($this->userInGroup('customer'))->get('admin/inquiries')->assertRedirect();

        $staff = $this->makeUser();
        $staff->addPermission('admin.access');
        $this->actingAs($staff)->get('admin/inquiries/' . $inquiry->id)->assertRedirect();

        $this->postAs($staff, 'admin/inquiries/' . $inquiry->id . '/quote', $this->quoteInput())->assertRedirect();
        $this->postAs($staff, 'admin/inquiries/' . $inquiry->id . '/decline')->assertRedirect();
        $this->seeInDatabase('inquiries', ['id' => $inquiry->id, 'status' => 'new', 'price_gross' => null]);
    }

    public function testTheListFiltersByStatusThroughHtmx(): void
    {
        $new    = $this->submitInquiry(['name' => 'Nová Zákazníčka']);
        $quoted = $this->quotedInquiry();
        $admin  = $this->admin();

        $page = $this->actingAs($admin)->get('admin/inquiries');
        $page->assertOK();
        $page->assertSee($new->number);
        $page->assertSee($quoted->number);
        $this->assertStringContainsString('hx-get', (string) $page->getBody());
        $this->assertNoInlineCode($page, 'admin/inquiries');

        $partial = $this->actingAs($admin)
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/inquiries', ['status' => 'quoted']);
        $body = (string) $partial->response()->getBody();
        $partial->assertOK();
        $this->assertStringContainsString('id="inquiries-table"', $body);
        $this->assertStringNotContainsString('page-header', $body);
        $this->assertStringContainsString($quoted->number, $body);
        $this->assertStringNotContainsString($new->number, $body);
    }

    public function testTheSellerQuotesAndRevises(): void
    {
        $inquiry = $this->submitInquiry();
        $admin   = $this->admin();

        $detail = $this->actingAs($admin)->get('admin/inquiries/' . $inquiry->id);
        $detail->assertOK();
        $detail->assertSee(lang('Inquiries.admin.sendQuote'));
        $this->assertNoInlineCode($detail, 'admin/inquiries/{id}');

        $invalid = $this->postAs($admin, 'admin/inquiries/' . $inquiry->id . '/quote', $this->quoteInput(['price' => 'veľa']));
        $invalid->assertRedirectTo(url_to('admin-inquiry-show', $inquiry->id));
        $this->seeInDatabase('inquiries', ['id' => $inquiry->id, 'status' => 'new']);

        $result = $this->postAs($admin, 'admin/inquiries/' . $inquiry->id . '/quote', $this->quoteInput(['price' => '1 249,50']));
        $result->assertRedirectTo(url_to('admin-inquiry-show', $inquiry->id));
        $result->assertSessionHas('message', lang('Inquiries.admin.quoteSent'));

        $quoted = $this->reloadInquiry($inquiry);
        $this->assertSame(InquiryStatus::Quoted, $quoted->status());
        $this->assertSame(124950, $quoted->price_gross);
        $this->assertSame((int) $admin->id, $quoted->quoted_by);
        $this->assertContains(InquiryMailer::QUOTE, array_column($this->queuedJobs(InquiryMailer::JOB), 'mail'));
        $this->seeInDatabase('audit_logs', ['action' => 'inquiry.status', 'subject_id' => $inquiry->id, 'user_id' => $admin->id]);

        $this->postAs($admin, 'admin/inquiries/' . $inquiry->id . '/quote', $this->quoteInput(['price' => '999']));
        $this->assertSame(2, $this->reloadInquiry($inquiry)->quote_revision);

        $this->actingAs($admin)->get('admin/inquiries/' . $inquiry->id)->assertSee(lang('Inquiries.admin.reviseQuote'));
    }

    public function testTheSellerDeclines(): void
    {
        $inquiry = $this->submitInquiry();
        $admin   = $this->admin();

        // It e-mails the customer, so the form asks first, as a danger dialog with its own button
        $page = $this->actingAs($admin)->get('admin/inquiries/' . $inquiry->id);
        $this->assertMatchesRegularExpression('#<form [^>]*data-decline-form\s+hx-confirm="' . preg_quote(esc(lang('Inquiries.admin.declineConfirm'), 'attr'), '#') . '" data-confirm-label="' . preg_quote(esc(lang('Inquiries.admin.declineConfirmLabel'), 'attr'), '#') . '">#', (string) $page->response()->getBody());

        $result = $this->postAs($admin, 'admin/inquiries/' . $inquiry->id . '/decline', ['decline_message' => 'We do not work with this material.']);

        $result->assertSessionHas('message', lang('Inquiries.admin.declined'));
        $this->seeInDatabase('inquiries', ['id' => $inquiry->id, 'status' => 'declined', 'decline_message' => 'We do not work with this material.']);
        $this->assertContains(InquiryMailer::DECLINED, array_column($this->queuedJobs(InquiryMailer::JOB), 'mail'));

        // A declined request takes no quote
        $this->postAs($admin, 'admin/inquiries/' . $inquiry->id . '/quote', $this->quoteInput());
        $this->seeInDatabase('inquiries', ['id' => $inquiry->id, 'status' => 'declined', 'price_gross' => null]);
    }

    public function testFlashedErrorsAreShownOnceOnThePage(): void
    {
        $inquiry = $this->submitInquiry();

        $result = $this->actingAs($this->admin())
            ->withSession(['errors' => ['price' => 'Zlá cena'], '__ci_vars' => ['errors' => 'new']])
            ->get('admin/inquiries/' . $inquiry->id);

        $body = (string) $result->response()->getBody();
        $this->assertSame(1, substr_count($body, 'Zlá cena'));
        $this->assertStringContainsString('<div class="alert alert-danger" role="alert">Zlá cena</div>', $body);
        $this->assertDoesNotMatchRegularExpression('#class="toast show border-danger".*?Zlá cena#s', $body);
    }

    public function testPhotosAreServedOnlyToTheAdmin(): void
    {
        $config  = config(InquiriesConfig::class);
        $inquiry = (new InquiryRequests($config, new InquiryPhotos($config)))->submit(SampleInquiryType::KEY, $this->inquiryInput(), [$this->images->jpeg(300, 200)], null, null, Locales::default());
        $admin   = $this->admin();

        $this->get('admin/inquiries/' . $inquiry->id . '/photos/0')->assertRedirect();

        $photo = $this->actingAs($admin)->get('admin/inquiries/' . $inquiry->id . '/photos/0');
        $photo->assertOK();
        $photo->assertHeader('Content-Type', 'image/jpeg');
        $photo->assertHeader('X-Content-Type-Options', 'nosniff');

        $detail = (string) $this->actingAs($admin)->get('admin/inquiries/' . $inquiry->id)->getBody();
        $this->assertStringContainsString('src="' . url_to('admin-inquiry-photo', $inquiry->id, 0) . '"', $detail);
    }

    public function testAnExpiredQuoteCanBeQuotedAgainWithANewValidity(): void
    {
        $quoted = $this->setValidUntil($this->quotedInquiry(), Time::yesterday()->toDateString());
        (new InquiryService())->expire();
        $this->assertSame(InquiryStatus::Expired, $this->reloadInquiry($quoted)->status());

        $this->postAs($this->admin(), 'admin/inquiries/' . $quoted->id . '/quote', $this->quoteInput());

        $this->assertSame(InquiryStatus::Quoted, $this->reloadInquiry($quoted)->status());
    }

    private function assertNoInlineCode(TestResponse $result, string $uri): void
    {
        $body = $result->getBody();
        $tags = [
            'inline <script>' => '#<script\b(?![^>]*\bsrc=)(?![^>]*\bnonce=)[^>]*>#i',
            'style attribute' => '#<[a-z][^>]*\sstyle\s*=#i',
            'event handler'   => '#<[a-z][^>]*\son[a-z]+\s*=#i',
        ];

        foreach ($tags as $what => $pattern) {
            $this->assertDoesNotMatchRegularExpression($pattern, $body, $what . ' on ' . $uri);
        }
    }
}
