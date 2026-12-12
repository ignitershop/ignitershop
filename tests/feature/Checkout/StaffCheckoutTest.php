<?php

declare(strict_types=1);

namespace Tests\Feature\Checkout;

use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;

/**
 * Staff do not buy from their staff account: the checkout sends them back
 * to the cart, which stays open to them.
 *
 * @internal
 */
final class StaffCheckoutTest extends AdminFeatureTestCase
{
    use CartFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    public function testStaffAreSentBackToTheCartFromEveryCheckoutRoute(): void
    {
        foreach (['admin', 'superadmin'] as $group) {
            $user = $this->userInGroup($group);

            foreach (['checkout', 'sk/checkout'] as $path) {
                // The request language may carry over from the localised path of an earlier request
                $this->assertMatchesRegularExpression('~/cart$~', (string) $this->actingAs($user)->get($path)->getRedirectUrl(), $path);
                $this->assertSame(lang('App.staffCheckout'), session()->getFlashdata('error'), $path);
            }

            foreach (['checkout', 'checkout/methods', 'checkout/contact', 'checkout/pickup-point', 'checkout/coupon', 'checkout/coupon/remove'] as $path) {
                $this->assertMatchesRegularExpression('~/cart$~', (string) $this->postAs($user, $path, ['terms' => '1'])->getRedirectUrl(), $path);
                $this->assertSame(lang('App.staffCheckout'), session()->getFlashdata('error'), $path);
            }
        }

        $this->seeNumRecords(0, 'orders', []);
    }

    public function testStaffCanStillAddToTheCartAndOpenIt(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $staff     = $this->admin();

        $this->postAs($staff, 'cart/items', ['variant_id' => (string) $variantId, 'quantity' => '1'])->assertRedirectTo(url_to('cart'));
        $this->seeInDatabase('cart_items', ['variant_id' => $variantId, 'quantity' => 1]);

        $this->actingAs($staff)->get('cart')->assertOK();
    }

    public function testCustomersAreNotTurnedAway(): void
    {
        $customer = $this->userInGroup('customer');

        $this->actingAs($customer)->get('checkout');

        // No cart: the checkout's own empty-cart note, not the staff one
        $this->assertNotSame(lang('App.staffCheckout'), session()->getFlashdata('error'));
    }

    public function testGuestsAreNotTurnedAway(): void
    {
        $this->get('checkout');

        $this->assertNotSame(lang('App.staffCheckout'), session()->getFlashdata('error'));
    }
}
