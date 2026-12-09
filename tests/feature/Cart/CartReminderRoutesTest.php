<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use Closure;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Cart\Libraries\CartReminderLinks;
use IgniterShop\Cart\Services\ReminderOptouts;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Cart\ReminderFixtures;

/**
 * The restore and unsubscribe links of the cart reminder, and the checkout
 * keeping the e-mail and consent on the cart.
 *
 * @internal
 */
final class CartReminderRoutesTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReminderFixtures;
    use SignsUrls;
    use FeatureTestTrait {
        populateGlobals as private populateRequestGlobals;
    }

    /**
     * Cookies the next requests carry.
     *
     * @var array<string, string>
     */
    private array $cookies = [];

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        // The shared response keeps the cookies of an earlier test
        Services::resetSingle('response');
        Services::resetSingle('redirectresponse');

        $this->seedShop();
        $this->useSigningKey();
        $this->useReminderConfig();
        $this->variantId = $this->makeVariant('LINK-1', 1500);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        Factories::reset('config');
        $this->restoreSigningKey();

        parent::tearDown();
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

    public function testTheRestoreLinkPointsTheCookieAtTheCart(): void
    {
        $cart = $this->abandonedCart($this->variantId);
        $url  = $this->relativeUrl((new CartReminderLinks())->restoreUrl($cart));

        $result = $this->get($url);

        $result->assertRedirectTo(url_to('cart'));
        $cookie = $result->response()->getCookie('cart');
        $this->assertInstanceOf(Cookie::class, $cookie);
        $this->assertSame($cart->public_id, $cookie->getValue());
        $this->assertTrue($cookie->isHTTPOnly());

        $this->cookies = ['cart' => $cookie->getValue()];
        $this->get('cart')->assertSee('Produkt LINK-1');
    }

    public function testAnExpiredRestoreLinkIsRefused(): void
    {
        $cart = $this->abandonedCart($this->variantId);
        $url  = $this->relativeUrl((new CartReminderLinks())->restoreUrl($cart));

        Time::setTestNow(Time::now()->addDays(8));
        $result = $this->get($url);

        $result->assertRedirectTo(url_to('cart'));
        $result->assertSessionHas('errors', ['reminder' => lang('Cart.reminder.linkExpired')]);
        $this->assertNull($result->response()->getCookie('cart'));
    }

    public function testATamperedRestoreLinkIsNotFound(): void
    {
        $cart  = $this->abandonedCart($this->variantId);
        $other = $this->abandonedCart($this->variantId, 'other@example.com');
        $url   = $this->relativeUrl((new CartReminderLinks())->restoreUrl($cart));

        foreach ([
            'cart/restore/' . $cart->public_id,
            str_replace('signature=', 'signature=x', $url),
            preg_replace('/expires=\d+/', 'expires=' . (time() + 999_999), $url),
            str_replace($cart->public_id, $other->public_id, $url),
        ] as $tampered) {
            $this->assertNotFound(fn (): TestResponse => $this->get((string) $tampered));
        }
    }

    public function testAnOrderedCartIsNotRestored(): void
    {
        $cart = $this->abandonedCart($this->variantId);
        $url  = $this->relativeUrl((new CartReminderLinks())->restoreUrl($cart));
        db_connect()->table('carts')->where('id', $cart->id)->update(['order_id' => $this->insertOrderRow()]);

        $result = $this->get($url);

        $result->assertRedirectTo(url_to('cart'));
        $result->assertSessionHas('errors', ['reminder' => lang('Cart.reminder.ordered')]);
        $this->assertNull($result->response()->getCookie('cart'));
    }

    public function testAnAccountCartAsksToSignIn(): void
    {
        $user = $this->makeUser();
        $cart = $this->abandonedCart($this->variantId, userId: (int) $user->id);

        $result = $this->get($this->relativeUrl((new CartReminderLinks())->restoreUrl($cart)));

        $result->assertRedirectTo(url_to('login'));
        $this->assertSame($cart->public_id, $result->response()->getCookie('cart')?->getValue());
    }

    public function testUnsubscribeAsksFirstThenRecordsTheOptOut(): void
    {
        $url  = $this->relativeUrl((new CartReminderLinks())->unsubscribeUrl('Jana@Example.com'));
        $hash = ReminderOptouts::hash('jana@example.com');

        $page = $this->get($url);
        $page->assertOK();
        $page->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $page->assertSee(lang('Cart.reminder.unsubscribe.button'));
        $this->dontSeeInDatabase('cart_reminder_optouts', ['email_hash' => $hash]);

        // A mail client's one-click POST carries no CSRF token
        $result = $this->post($url, ['List-Unsubscribe' => 'One-Click']);
        $result->assertOK();
        $result->assertSee(lang('Cart.reminder.unsubscribe.done'));
        $this->seeInDatabase('cart_reminder_optouts', ['email_hash' => $hash]);

        // Again: still one row
        $this->post($url)->assertOK();
        $this->seeNumRecords(1, 'cart_reminder_optouts', ['email_hash' => $hash]);
    }

    public function testATamperedUnsubscribeLinkIsNotFound(): void
    {
        $url   = $this->relativeUrl((new CartReminderLinks())->unsubscribeUrl('jana@example.com'));
        $other = ReminderOptouts::hash('someone@example.com');

        foreach ([
            'cart/unsubscribe/' . ReminderOptouts::hash('jana@example.com'),
            str_replace('signature=', 'signature=x', $url),
            str_replace(ReminderOptouts::hash('jana@example.com'), $other, $url),
        ] as $tampered) {
            $this->assertNotFound(fn (): TestResponse => $this->get($tampered));
            $this->assertNotFound(fn (): TestResponse => $this->post($tampered));
        }

        $this->seeNumRecords(0, 'cart_reminder_optouts', []);
    }

    public function testCheckoutKeepsTheAddressOnlyWithConsent(): void
    {
        $cart          = $this->abandonedCart($this->variantId, null, false);
        $this->cookies = ['cart' => $cart->public_id];

        $this->contact(['email' => ' Jana@Example.com ', 'marketing_consent' => '1'])->assertOK();

        $fresh = $this->freshCart((int) $cart->id);
        $this->assertSame('jana@example.com', $fresh->email);
        $this->assertTrue($fresh->hasMarketingConsent());
        $this->assertSame(Locales::default(), $fresh->locale);

        $this->contact(['email' => 'jana@example.com'])->assertOK();

        $fresh = $this->freshCart((int) $cart->id);
        $this->assertNull($fresh->email);
        $this->assertFalse($fresh->hasMarketingConsent());
    }

    public function testCheckoutKeepsNothingWhileRemindersAreOff(): void
    {
        $this->useReminderConfig(['enabled' => false]);
        $cart          = $this->abandonedCart($this->variantId, null, false);
        $this->cookies = ['cart' => $cart->public_id];

        $this->contact(['email' => 'jana@example.com', 'marketing_consent' => '1'])->assertOK();

        $this->assertNull($this->freshCart((int) $cart->id)->email);
    }

    /**
     * @param array<string, string> $data
     */
    private function contact(array $data): TestResponse
    {
        return $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/contact', $data + [csrf_token() => csrf_hash()]);
    }

    /**
     * @param Closure(): TestResponse $request
     */
    private function assertNotFound(Closure $request): void
    {
        try {
            $request()->assertStatus(404);
        } catch (PageNotFoundException) {
            // the 404 page
        }
    }
}
