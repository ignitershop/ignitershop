<?php

declare(strict_types=1);

namespace Tests\Feature\Inquiries;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Entities\CartItem;
use IgniterShop\Cart\Models\CartItemModel;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Enums\InquiryStatus;
use IgniterShop\Inquiries\Libraries\QuoteLinks;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Inquiries\Services\InquiryService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Inquiries\InquiryFixtures;
use IgniterShop\Testing\Inquiries\SampleInquiryType;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Inquiries\SampleRequestController;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * The customer's request pages: the submission and confirmation every
 * type's form shares (through a sample type's form, as the platform has
 * none of its own), the signed quote page and accepting it into the cart.
 *
 * @internal
 */
final class InquiryPagesTest extends DatabaseTestCase
{
    use CartFixtures;
    use FeatureTestTrait {
        populateGlobals as private populateRequestGlobals;
    }
    use InquiryFixtures;
    use OrderFixtures;
    use ReturnsFixtures;
    use SignsUrls;

    /**
     * Cookies the next requests carry.
     *
     * @var array<string, string>
     */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();
        $this->cookies = [];

        // A fresh rate limit for every test
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');

        // The form a package would add for its request type
        $routes = service('routes')->loadRoutes();
        $routes->get('sample-request', '\\' . SampleRequestController::class . '::form', ['as' => 'sample-request']);
        $routes->post('sample-request', '\\' . SampleRequestController::class . '::submit', ['as' => 'sample-request-submit', 'filter' => 'inquiries-throttle']);
        $routes->get('sample-request/sent/([0-9A-HJKMNP-TV-Z]{26})', '\\' . SampleRequestController::class . '::sent/$1', ['as' => 'sample-request-sent']);
    }

    protected function tearDown(): void
    {
        auth()->logout();
        $this->restoreEncryptionKey();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');

        parent::tearDown();
    }

    public function testASubmitConfirmsAndOnlyTheSenderSeesTheConfirmation(): void
    {
        $result = $this->postForm('sample-request', $this->inquiryInput());

        $inquiry = model(InquiryModel::class, false)->where('email', 'jana@example.com')->first();
        $this->assertInstanceOf(Inquiry::class, $inquiry);
        $this->assertSame(SampleInquiryType::KEY, $inquiry->type);
        $result->assertRedirectTo(url_to('sample-request-sent', $inquiry->public_id));
        $this->withSession();

        $sent = $this->get('sample-request/sent/' . $inquiry->public_id);
        $sent->assertOK();
        $sent->assertSee($inquiry->number);
        $sent->assertSee('120 × 80 cm');
        $sent->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertNoInlineCode($sent, 'sample-request/sent');

        $this->withSession([]);
        $this->expectException(PageNotFoundException::class);
        $this->get('sample-request/sent/' . $inquiry->public_id);
    }

    public function testAnInvalidSubmitGoesBackWithErrors(): void
    {
        $result = $this->postForm('sample-request', $this->inquiryInput(['size' => '', 'email' => 'x']));

        $result->assertRedirectTo(url_to('sample-request'));
        $result->assertSessionHas('errors');
        $errors = $_SESSION['errors'] ?? null;
        $this->assertIsArray($errors);
        $this->assertArrayHasKey('size', $errors);
        $this->assertArrayHasKey('email', $errors);
        $this->dontSeeInDatabase('inquiries', ['email' => 'x']);
    }

    public function testTheSubmitIsRateLimited(): void
    {
        $limit = config(InquiriesConfig::class)->attemptsPerMinute;

        for ($i = 0; $i < $limit; $i++) {
            $this->postForm('sample-request', ['size' => ''])->assertRedirect();
        }

        $this->postForm('sample-request', ['size' => ''])->assertStatus(429);
    }

    public function testTheQuotePageNeedsAValidSignature(): void
    {
        $quoted = $this->quotedInquiry();
        $url    = $this->relativeUrl((new QuoteLinks())->pageUrl($quoted));

        $result = $this->get($url);
        $result->assertOK();
        $result->assertSee(lang('Inquiries.quote.noWithdrawal'));
        $result->assertSee(lang('Inquiries.quote.confirm'));
        $result->assertSee(format_money(49980));
        $result->assertSee(lang('Inquiries.quote.order'));
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertNoInlineCode($result, 'quotes');

        foreach ([
            'quotes/' . $quoted->public_id,
            str_replace('signature=', 'signature=x', $url),
            preg_replace('/expires=\d+/', 'expires=' . (time() + 999_999), $url),
        ] as $tampered) {
            try {
                $this->get((string) $tampered);
                $this->fail('A tampered quote link opened: ' . $tampered);
            } catch (PageNotFoundException) {
            }
        }
    }

    public function testAnExpiredLinkShowsThatTheQuoteExpired(): void
    {
        $quoted = $this->quotedInquiry();
        $url    = $this->relativeUrl((new QuoteLinks())->pageUrl($quoted));

        Time::setTestNow(Time::today()->addDays(20));

        try {
            $result = $this->get($url);
        } finally {
            Time::setTestNow();
        }

        $result->assertOK();
        // No order button ("Order" alone is too common a word to look for)
        $this->assertStringNotContainsString('>' . esc(lang('Inquiries.quote.order')) . '</button>', $this->body($result));
        $this->assertStringContainsString('data-quote-expired', $this->body($result));
    }

    public function testAcceptingNeedsTheConfirmationThenPutsTheQuoteIntoTheCartOnce(): void
    {
        $quoted = $this->quotedInquiry();
        $accept = $this->relativeUrl((new QuoteLinks())->acceptUrl($quoted));

        $without = $this->postForm($accept, ['revision' => '1']);
        $without->assertRedirect();
        $this->assertSame(InquiryStatus::Quoted, $this->reloadInquiry($quoted)->status());

        $result = $this->postForm($accept, ['revision' => '1', 'confirm' => '1', 'price' => '1', 'unit_price_gross' => '1', 'quantity' => '9']);
        $result->assertRedirectTo(url_to('cart'));

        $accepted = $this->reloadInquiry($quoted);
        $this->assertSame(InquiryStatus::Accepted, $accepted->status());
        $item = model(CartItemModel::class, false)->where('inquiry_id', $quoted->id)->first();
        $this->assertNotNull($item);
        $this->assertSame(2, $item->quantity);

        // The tampered price never reached anything
        $cart = model(CartModel::class, false)->find($item->cart_id);
        $this->assertInstanceOf(Cart::class, $cart);
        $this->cookies = ['cart' => $cart->public_id];
        $page          = $this->get('cart');
        $page->assertSee(format_money(49980));
        $page->assertSee(lang('Cart.madeToMeasure'));
        $this->assertNoInlineCode($page, 'cart');

        // Accepting the same quote again (another revision) is refused
        $again = $this->postForm($accept, ['revision' => '0', 'confirm' => '1']);
        $again->assertRedirect();
        $this->assertSame(1, model(CartItemModel::class, false)->where('inquiry_id', $quoted->id)->countAllResults());
    }

    public function testCartPostsCannotChangeTheQuotedPriceOrQuantity(): void
    {
        $quoted = $this->quotedInquiry();
        $carts  = new CartService();
        $cart   = $carts->create();
        (new InquiryService())->accept($quoted, 1, $cart);
        $item = model(CartItemModel::class, false)->findByInquiry((int) $cart->id, $quoted->id);
        $this->assertInstanceOf(CartItem::class, $item);
        $this->cookies = ['cart' => $cart->public_id];

        // Changing the quantity is refused
        $this->postForm('cart/items/' . $item->id, ['quantity' => '10'])->assertRedirectTo(url_to('cart'));
        $this->seeInDatabase('cart_items', ['id' => $item->id, 'quantity' => 2]);

        // Adding with an inquiry id or a price adds nothing priced from the request
        $this->postForm('cart/items', ['inquiry_id' => (string) $quoted->id, 'price_gross' => '1', 'quantity' => '1']);
        $this->assertSame(1, model(CartItemModel::class, false)->where('cart_id', $cart->id)->countAllResults());

        $totals = (new CartCalculator())->calculate($cart);
        $this->assertSame(49980, $totals->subtotalGross);
    }

    /**
     * FeatureTestTrait has no way to send cookies; add them to each request.
     *
     * @param array<array-key, mixed>|null $params
     */
    protected function populateGlobals(string $name, IncomingRequest $request, ?array $params = null): IncomingRequest
    {
        $request = $this->populateRequestGlobals($name, $request, $params);
        $request->setGlobal('cookie', $this->cookies);

        return $request;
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

        Services::resetSingle('security');

        $response = $this->withSession([...$this->session, $tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
        $this->withSession();

        return $response;
    }

    private function assertNoInlineCode(TestResponse $result, string $uri): void
    {
        $this->assertSame(200, $result->response()->getStatusCode(), $uri);

        $body = $this->body($result);
        $tags = [
            'inline <script>'       => '#<script\b(?![^>]*\bsrc=)(?![^>]*\btype="application/ld\+json")(?![^>]*\bnonce=)[^>]*>#i',
            '<style> without nonce' => '#<style\b(?![^>]*\bnonce=)[^>]*>#i',
            'style attribute'       => '#<[a-z][^>]*\sstyle\s*=#i',
            'event handler'         => '#<[a-z][^>]*\son[a-z]+\s*=#i',
            'javascript: URL'       => '#\b(?:href|src|action)\s*=\s*["\']?\s*javascript:#i',
        ];

        foreach ($tags as $what => $pattern) {
            $this->assertDoesNotMatchRegularExpression($pattern, $body, $what . ' on ' . $uri);
        }
    }

    private function body(TestResponse $result): string
    {
        return html_entity_decode((string) $result->response()->getBody(), ENT_QUOTES | ENT_HTML5);
    }
}
