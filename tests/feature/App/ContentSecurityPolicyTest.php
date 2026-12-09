<?php

declare(strict_types=1);

namespace Tests\Feature\App;

use CodeIgniter\Config\Factories;
use CodeIgniter\HTTP\ContentSecurityPolicy;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\ContentSecurityPolicy as CSPConfig;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Core\Config\ContentSecurity;
use IgniterShop\Pages\Database\Seeds\LegalPagesSeeder;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Account\AccountFixtures;
use Tests\Support\Discounts\DiscountFixtures;

/**
 * The Content-Security-Policy, and pages that live within it: no inline
 * script, style, style attribute or event handler without a nonce.
 *
 * @internal
 */
final class ContentSecurityPolicyTest extends DatabaseTestCase
{
    use DiscountFixtures;
    use AccountFixtures;
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait {
        populateGlobals as private populateRequestGlobals;
    }
    use OrderFixtures;

    // The platform alone names no third party: carriers, gateways and other
    // domains add their origins through ContentSecurity::$sourceProviders
    // (ContentSecuritySourcesTest). frame-src 'self' is the PDF preview of
    // stored files. blob: images are the admin's previews of photos chosen
    // for upload.
    private const string POLICY = "base-uri 'self'; connect-src 'self'; default-src 'self'; font-src 'self'; "
        . "form-action 'self'; frame-ancestors 'none'; frame-src 'self'; "
        . "img-src 'self' data: blob:; object-src 'none'; script-src 'self'; style-src 'self'";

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
        $this->seed(LegalPagesSeeder::class);
        $this->cookies = [];
    }

    protected function tearDown(): void
    {
        auth()->logout();

        parent::tearDown();
    }

    public function testThePolicyIsEnabledAndStrict(): void
    {
        $this->assertTrue(config('App')->CSPEnabled);

        // Without the origins of whatever add-ons are installed
        $sources                  = new ContentSecurity();
        $sources->sourceProviders = [];
        Factories::injectMock('config', ContentSecurity::class, $sources);

        $response = service('response', null, false);
        (new ContentSecurityPolicy(new CSPConfig()))->finalize($response);
        Factories::reset('config');

        // upgrade-insecure-requests is added in production only
        $this->assertSame(self::POLICY, $response->getHeaderLine('Content-Security-Policy'));
        $this->assertFalse($response->hasHeader('Content-Security-Policy-Report-Only'));
    }

    public function testPagesSendThePolicy(): void
    {
        $result = $this->get('/');
        $policy = $this->policy($result);

        foreach (["default-src 'self'", "frame-ancestors 'none'", "object-src 'none'", "form-action 'self'", "base-uri 'self'", "img-src 'self' data: blob:"] as $directive) {
            $this->assertStringContainsString($directive, $policy);
        }
        $this->assertStringNotContainsString('unsafe-inline', $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);
        $this->assertSame('SAMEORIGIN', $result->response()->getHeaderLine('X-Frame-Options'));
    }

    public function testStorefrontPagesHaveNoInlineCode(): void
    {
        $categoryId = (new CategoryService())->create(['is_active' => true], [Locales::default() => ['name' => 'Doplnky'], Locales::second() => ['name' => 'Accessories']]);
        $variantId  = $this->makeVariant('CSP-1', 2490);
        $productId  = (int) model(ProductVariantModel::class, false)->find($variantId)?->product_id;
        (new ProductService())->setCategories($productId, [$categoryId]);

        foreach (['/', 'c/doplnky', 'p/produkt-csp-1', 'cart', 'login', 'register'] as $uri) {
            $this->assertNoInlineCode($this->get($uri), $uri);
        }

        $this->cookies = ['cart' => $this->cartWith([$variantId => 1])->public_id];

        foreach (['cart', 'checkout'] as $uri) {
            $this->assertNoInlineCode($this->get($uri), $uri);
        }
    }

    public function testAccountPagesHaveNoInlineCode(): void
    {
        $customer = $this->makeCustomerUser();

        foreach (['account', 'account/profile', 'account/addresses', 'account/orders'] as $uri) {
            $this->assertNoInlineCode($this->actingAs($customer)->get($uri), $uri);
        }
    }

    public function testAdminPagesHaveNoInlineCode(): void
    {
        $variantId = $this->makeVariant('CSP-2', 1990);
        $productId = (int) model(ProductVariantModel::class, false)->find($variantId)?->product_id;
        $order     = $this->placeOrder([$variantId => 1]);
        $admin     = $this->userInGroup('superadmin');
        $discount  = $this->makeDiscount(['code' => 'CSP']);

        foreach (['admin', 'admin/catalog/products', 'admin/catalog/products/' . $productId, 'admin/orders', 'admin/orders/' . $order->id, 'admin/staff', 'admin/discounts', 'admin/discounts/new', 'admin/discounts/' . $discount] as $uri) {
            $this->assertNoInlineCode($this->actingAs($admin)->get($uri), $uri);
        }

        // Every sidebar entry, with a flash message as a toast
        foreach (['admin/orders/shipments', 'admin/inquiries', 'admin/withdrawals', 'admin/complaints', 'admin/invoices', 'admin/catalog/categories', 'admin/catalog/options', 'admin/customers', 'admin/pages', 'admin/shipping-methods', 'admin/payment-methods', 'admin/settings', 'admin/audit'] as $uri) {
            $this->assertNoInlineCode($this->actingAs($admin)->withSession(['message' => 'OK', 'error' => 'Chyba'])->get($uri), $uri);
        }

        // The colours are a stylesheet of their own, not an inline style
        $theme = $this->actingAs($admin)->get('admin/theme.css');
        $this->assertSame(200, $theme->response()->getStatusCode());
        $this->assertStringStartsWith('text/css', $theme->response()->getHeaderLine('Content-Type'));
    }

    public function testTheHoneypotIsHiddenWithoutAnInlineStyle(): void
    {
        $body = $this->body($this->get('login'));

        $this->assertStringContainsString('<div hidden><label>', $body);
        $this->assertStringContainsString('name="' . config('Honeypot')->name . '"', $body);
    }

    public function testHtmxDoesNotInjectStylesOrEval(): void
    {
        $body = $this->body($this->get('/'));

        $this->assertSame(1, preg_match('#<meta name="htmx-config" content=\'([^\']+)\'>#', $body, $match));
        $config = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);

        $this->assertFalse($config['includeIndicatorStyles']);
        $this->assertFalse($config['allowEval']);
        $this->assertFalse($config['allowScriptTags']);
        $this->assertSame(0, $config['historyCacheSize']);
        $this->assertStringContainsString('css/htmx.css', $body);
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

    private function userInGroup(string $group): User
    {
        /** @var User $user */
        $user = fake(UserModel::class);
        $user->addGroup($group);

        return $user;
    }

    private function assertNoInlineCode(TestResponse $result, string $uri): void
    {
        $this->assertSame(200, $result->response()->getStatusCode(), $uri);
        $this->assertNotSame('', $this->policy($result), $uri);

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

    /**
     * The response with its CSP header built, as Response::send() does.
     */
    private function policy(TestResponse $result): string
    {
        $response = $result->response();

        if (! $response->hasHeader('Content-Security-Policy')) {
            $response->getCSP()->finalize($response);
        }

        return $response->getHeaderLine('Content-Security-Policy');
    }

    private function body(TestResponse $result): string
    {
        $this->policy($result);

        return (string) $result->response()->getBody();
    }
}
