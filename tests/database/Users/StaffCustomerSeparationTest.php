<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Account\Exceptions\AccountException;
use IgniterShop\Account\Services\AccountService;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Config\AuthGroups;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Wishlist\WishlistFixtures;

/**
 * Staff and customer accounts are kept apart: signing in with a staff
 * account never attaches a guest cart, wishlist or orders to it, and a
 * staff account cannot place an order.
 *
 * @internal
 */
final class StaffCustomerSeparationTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use WishlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    public function testLoggingInAsStaffLeavesTheGuestCartAlone(): void
    {
        $staff = $this->staff('admin');
        $guest = (new CartService())->create();
        $this->withCartCookie($guest->public_id);

        Events::trigger('login', $staff);

        $this->seeInDatabase('carts', ['id' => $guest->id, 'user_id' => null]);
    }

    public function testLoggingInAsStaffForgetsTheGuestCartCookie(): void
    {
        $staff = $this->staff('admin');
        $guest = (new CartService())->create();
        $this->withCartCookie($guest->public_id);

        Events::trigger('login', $staff);

        $this->assertSame('', (string) service('response')->getCookie('cart')?->getValue());
    }

    public function testACustomGroupThatMayOpenTheAdminIsStaffToo(): void
    {
        $config                    = config(AuthGroups::class);
        $config->groups['support'] = ['title' => 'Support', 'description' => 'Custom group'];
        $config->matrix['support'] = ['admin.access'];

        try {
            $user  = $this->staff('support', 'help@example.com');
            $guest = (new CustomerService())->findOrCreateForEmail('help@example.com');
            $cart  = (new CartService())->create();
            $this->withCartCookie($cart->public_id);

            Events::trigger('login', $user);

            $this->assertNull((new CustomerService())->linkUser($user));
            $this->seeInDatabase('customers', ['id' => $guest->id, 'user_id' => null]);
            $this->seeInDatabase('carts', ['id' => $cart->id, 'user_id' => null]);

            $this->assertAccountRefused($user);

            $this->expectException(OrderException::class);
            (new OrderPlacementService())->place($this->cartWith([$this->makeVariant('B-1', 1000) => 1]), $this->checkoutData(['userId' => (int) $user->id]));
        } finally {
            unset($config->groups['support'], $config->matrix['support']);
        }
    }

    public function testLoggingInAsACustomerStillMergesTheGuestCart(): void
    {
        $customer = $this->makeUser();
        $customer->addGroup('customer');
        $guest = (new CartService())->create();
        $this->withCartCookie($guest->public_id);

        Events::trigger('login', $customer);

        $this->seeInDatabase('carts', ['id' => $guest->id, 'user_id' => $customer->id]);
    }

    public function testLoggingInAsStaffLeavesTheGuestWishlistAlone(): void
    {
        $staff = $this->staff('superadmin');
        $list  = $this->listWith(null, [$this->makeProduct('W-1')]);
        $this->withWishlistCookie($list->public_id);

        Events::trigger('login', $staff);

        $this->seeInDatabase('wishlists', ['id' => $list->id, 'user_id' => null]);
    }

    public function testLoggingInAsStaffDoesNotLinkAGuestCustomerWithTheSameEmail(): void
    {
        $guest = (new CustomerService())->findOrCreateForEmail('boss@example.com', ['first_name' => 'Boss']);
        $staff = $this->staff('admin', 'boss@example.com');

        Events::trigger('login', $staff);

        $this->assertNull((new CustomerService())->linkUser($staff));
        $this->seeInDatabase('customers', ['id' => $guest->id, 'user_id' => null]);
    }

    public function testAnAlreadyLinkedRecordOfAStaffAccountStaysLinked(): void
    {
        $staff    = $this->staff('admin', 'boss@example.com');
        $customer = (new CustomerService())->findOrCreateForEmail('boss@example.com');
        model(CustomerModel::class, false)->update($customer->id, ['user_id' => $staff->id]);

        $this->assertSame($customer->id, (new CustomerService())->linkUser($staff)?->id);
    }

    public function testAStaffAccountGetsNoCustomerRecordFromTheAccountArea(): void
    {
        $staff = $this->staff('admin', 'boss@example.com');

        try {
            (new AccountService())->customerFor($staff);
            $this->fail('A staff account must have no customer.');
        } catch (AccountException) {
            $this->dontSeeInDatabase('customers', ['email' => 'boss@example.com']);
        }
    }

    public function testAStaffAccountCannotPlaceAnOrder(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $staff     = $this->staff('admin', 'boss@example.com');

        try {
            (new OrderPlacementService())->place($this->cartWith([$variantId => 1]), $this->checkoutData(['userId' => (int) $staff->id]));
            $this->fail('Placing an order as staff must be refused.');
        } catch (OrderException $e) {
            $this->assertSame(lang('App.staffCheckout'), $e->getErrors()['cart']);
        }

        $this->seeNumRecords(0, 'orders', []);
        $this->dontSeeInDatabase('customers', ['user_id' => $staff->id]);
    }

    public function testAGuestAndACustomerStillPlaceOrders(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $customer  = $this->makeUser();
        $customer->addGroup('customer');

        $this->placeOrder([$variantId => 1]);
        $this->placeOrder([$variantId => 1], ['userId' => (int) $customer->id, 'email' => 'other@example.com']);

        $this->seeNumRecords(2, 'orders', []);
    }

    private function assertAccountRefused(User $user): void
    {
        try {
            (new AccountService())->customerFor($user);
        } catch (AccountException) {
            $this->seeNumRecords(1, 'customers', ['email' => (string) $user->email]);

            return;
        }

        $this->fail('A staff account must have no customer.');
    }

    private function staff(string $group, string $email = 'staff@example.com'): User
    {
        $users = model(UserModel::class);
        $users->save(new User(['email' => $email, 'password' => 'Trieda-Lipa-4821', 'active' => true]));
        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        $user->addGroup($group);

        return $user;
    }
}
