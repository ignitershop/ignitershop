<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Models\UserModel;

/**
 * Staff have no customer account: its pages lead to the admin profile,
 * and the storefront menus offer the admin and the profile instead.
 *
 * @internal
 */
final class StaffAccountTest extends AdminFeatureTestCase
{
    use OrderFixtures;

    public function testAccountPagesSendStaffToTheirProfile(): void
    {
        foreach (['admin', 'superadmin'] as $group) {
            $user = $this->userInGroup($group);

            foreach (['account', 'account/profile', 'account/addresses', 'account/privacy', 'account/wishlist'] as $path) {
                $result = $this->actingAs($user)->get($path);

                $result->assertRedirectTo(url_to('admin-profile'));
                $this->assertSame(lang('App.staffAccount'), session()->getFlashdata('message'), $path);
            }

            $this->postAs($user, 'account/profile/password', ['current_password' => 'x'])->assertRedirectTo(url_to('admin-profile'));
        }
    }

    public function testTheLocalisedAccountPagesRedirectToo(): void
    {
        $user = $this->userInGroup('admin');

        foreach (['sk/account', 'sk/account/privacy', 'sk/account/profile'] as $path) {
            $this->actingAs($user)->get($path)->assertRedirectTo(url_to('admin-profile'));
        }
    }

    public function testTheOrderPagesStayOpenToStaff(): void
    {
        $users = model(UserModel::class);
        $users->save(new User(['email' => 'boss@example.com', 'password' => 'Trieda-Lipa-4821', 'active' => true]));
        /** @var User $staff */
        $staff = $users->findById($users->getInsertID());
        $staff->addGroup('admin');

        foreach (['account/orders', 'sk/account/orders'] as $path) {
            $result = $this->actingAs($staff)->get($path);

            $result->assertOK();
            $this->assertNull($result->getRedirectUrl(), $path);
        }
    }

    public function testAStaffMemberWithoutACustomerSeesNoOrdersAndNoOrderPage(): void
    {
        $users = model(UserModel::class);
        $users->save(new User(['email' => 'boss@example.com', 'password' => 'Trieda-Lipa-4821', 'active' => true]));
        /** @var User $staff */
        $staff = $users->findById($users->getInsertID());
        $staff->addGroup('admin');
        // A guest order under the same address must not turn up
        $this->insertOrderRow('boss@example.com');

        $list = $this->actingAs($staff)->get('account/orders');
        $list->assertOK();
        $list->assertSee(lang('Account.orders.empty'));
        $this->dontSeeInDatabase('customers', ['user_id' => $staff->id]);

        $order = model(OrderModel::class, false)->first();
        $this->expectException(PageNotFoundException::class);
        $this->actingAs($staff)->get('account/orders/' . $order->public_id);
    }

    public function testLookalikePathsAreNotOrderPages(): void
    {
        $user = $this->userInGroup('admin');

        foreach (['account/ordersX', 'account/orders/../privacy', 'account/orders/01HZZZZZZZZZZZZZZZZZZZZZZZ/x'] as $path) {
            // No route matches the first two, so the router answers 404 before any filter; anything routed is redirected
            try {
                $result = $this->actingAs($user)->get($path);
            } catch (PageNotFoundException) {
                continue;
            }

            $result->assertRedirectTo(url_to('admin-profile'));
        }
    }

    public function testStaffCannotOpenAnotherUsersOrder(): void
    {
        $users = model(UserModel::class);
        $users->save(new User(['email' => 'boss@example.com', 'password' => 'Trieda-Lipa-4821', 'active' => true]));
        /** @var User $staff */
        $staff = $users->findById($users->getInsertID());
        $staff->addGroup('admin');

        $this->expectException(PageNotFoundException::class);
        $this->actingAs($staff)->get('account/orders/01HZZZZZZZZZZZZZZZZZZZZZZZ');
    }

    public function testCustomersKeepTheirAccount(): void
    {
        $users = model(UserModel::class);
        $users->save(new User(['email' => 'jana@example.com', 'password' => 'Trieda-Lipa-4821', 'active' => true]));
        /** @var User $customer */
        $customer = $users->findById($users->getInsertID());
        $customer->addGroup('customer');

        $result = $this->actingAs($customer)->get('account/privacy');

        $result->assertOK();
        $this->assertNull($result->getRedirectUrl());
    }

    public function testStorefrontMenusOfStaffLeadToTheAdminAndTheProfile(): void
    {
        $body = (string) $this->actingAs($this->userInGroup('admin'))->get('/')->response()->getBody();

        $this->assertStringContainsString('href="' . esc(url_to('admin-profile')) . '"', $body);
        $this->assertStringContainsString('href="' . esc(url_to('admin-dashboard')) . '"', $body);
        $this->assertStringContainsString(lang('Shop.nav.myProfile'), $body);
        $this->assertStringNotContainsString('href="' . esc(url_to('account')) . '"', $body);
        $this->assertStringNotContainsString('href="' . esc(url_to('account-orders')) . '"', $body);
        $this->assertStringContainsString(lang('Shop.nav.logout'), $body);
    }

    public function testStorefrontMenusOfCustomersAreUnchanged(): void
    {
        $body = (string) $this->actingAs($this->userInGroup('customer'))->get('/')->response()->getBody();

        $this->assertStringContainsString('href="' . esc(url_to('account')) . '"', $body);
        $this->assertStringNotContainsString('href="' . esc(url_to('admin-profile')) . '"', $body);
    }
}
