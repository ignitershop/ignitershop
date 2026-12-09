<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use CodeIgniter\Config\Services;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Discounts\DiscountFixtures;

/**
 * The admin's global search (admin/search) and the command palette.
 *
 * @internal
 */
final class AdminSearchTest extends AdminFeatureTestCase
{
    use DiscountFixtures;
    use OrderFixtures;

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/search?q=jana');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerIsDenied(): void
    {
        $this->customerRecords();

        $result = $this->actingAs($this->userInGroup('customer'))
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/search?q=jana');

        $result->assertRedirect();
        $result->assertDontSee('jana@example.com');
    }

    public function testHtmxGetsTheResultsGroupedWithoutTheLayout(): void
    {
        $this->customerRecords();

        $result = $this->actingAs($this->admin())
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/search?q=jana');

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringNotContainsString('<html', $body);
        $result->assertSee(lang('Orders.admin.nav'));
        $result->assertSee(lang('Customers.admin.nav'));
        $result->assertSee(lang('Orders.admin.order', ['2026000042']));
        $result->assertSee('role="option"');
    }

    public function testWithoutHtmxTheFullResultsPageIsShown(): void
    {
        $this->customerRecords();

        $result = $this->actingAs($this->admin())->get('admin/search?q=2026000042');

        $result->assertOK();
        $result->assertSee('<html');
        $result->assertSee(lang('Admin.search.title'));
        $result->assertSee(lang('Orders.admin.order', ['2026000042']));
        $result->assertSee('value="2026000042"');
    }

    public function testABoostedRequestGetsTheFullPage(): void
    {
        // The shared response keeps headers (a Content-Type) from earlier tests
        Services::resetSingle('response');

        $result = $this->actingAs($this->admin())
            ->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true', 'HX-Current-URL' => site_url('admin')])
            ->get('admin/search?q=x');

        $result->assertOK();
        $result->assertSee('<html');
        $result->assertSee(lang('Admin.search.tooShort', [2]));
    }

    public function testResultsNeedTheModulePermission(): void
    {
        $this->customerRecords();
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $result = $this->actingAs($user)
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/search?q=jana');

        $result->assertOK();
        $result->assertDontSee('jana@example.com');
        $result->assertDontSee(lang('Orders.admin.nav'));
    }

    public function testNoResultsAndShortQueries(): void
    {
        $admin = $this->admin();

        $partial = $this->actingAs($admin)->withHeaders(['HX-Request' => 'true'])->get('admin/search?q=nothing-matches');
        $partial->assertOK();
        $this->assertStringNotContainsString('role="option"', (string) $partial->response()->getBody());

        $page = $this->actingAs($admin)->withHeaders([])->get('admin/search?q=nothing-matches');
        $page->assertSee(lang('Admin.search.noResults', ['nothing-matches']));
    }

    public function testInvoicesAreFoundByNumberAndCustomerName(): void
    {
        $this->customerRecords();
        $invoiceId = $this->invoiceRecord('FA2026000007');

        $byNumber = $this->actingAs($this->admin())->withHeaders(['HX-Request' => 'true'])->get('admin/search?q=FA2026000007');
        $byNumber->assertSee(lang('Invoices.admin.title'));
        $byNumber->assertSee(lang('Invoices.type.invoice') . ' FA2026000007');
        $byNumber->assertSee(url_to('admin-invoice-show', $invoiceId));

        $byName = $this->actingAs($this->admin())->withHeaders(['HX-Request' => 'true'])->get('admin/search?q=jana+novakova');
        $byName->assertSee(lang('Invoices.type.invoice') . ' FA2026000007');

        // Invoices need orders.manage, like their admin screens
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');
        $user->addPermission('discounts.manage');

        $denied = $this->actingAs($user)->withHeaders(['HX-Request' => 'true'])->get('admin/search?q=FA2026000007');
        $denied->assertOK();
        $denied->assertDontSee('FA2026000007');
    }

    public function testDiscountsAreFoundByCodeAndName(): void
    {
        $coupon    = $this->makeDiscount(['code' => 'JESEN10'], [], [], 'Jesenný výpredaj');
        $automatic = $this->makeDiscount([], [], [], 'Vernostná zľava');

        $byCode = $this->actingAs($this->admin())->withHeaders(['HX-Request' => 'true'])->get('admin/search?q=jesen10');
        $byCode->assertSee(lang('Discounts.admin.nav'));
        $byCode->assertSee('Jesenný výpredaj');
        $byCode->assertSee(url_to('admin-discount-edit', $coupon));
        $byCode->assertDontSee('Vernostná zľava');

        $byName = $this->actingAs($this->admin())->withHeaders(['HX-Request' => 'true'])->get('admin/search?q=vernostn');
        $byName->assertSee(url_to('admin-discount-edit', $automatic));
        $byName->assertSee(lang('Discounts.admin.automatic'));

        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $denied = $this->actingAs($user)->withHeaders(['HX-Request' => 'true'])->get('admin/search?q=jesen10');
        $denied->assertDontSee('Jesenný výpredaj');
    }

    public function testTheOrderQuickFiltersAreQuickActions(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertSee(lang('Orders.quick.actions.toShip'));
        $result->assertSee(lang('Orders.quick.actions.unpaid'));
        $result->assertSee('admin/orders?quick=toShip');
        $result->assertSee('admin/orders?quick=unpaid');

        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $this->actingAs($user)->get('admin')->assertDontSee(lang('Orders.quick.actions.toShip'));
    }

    public function testThePaletteIsInTheTopBarWithTheQuickActionsTheUserMayOpen(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertOK();
        $result->assertSee('x-data="commandPalette"');
        $result->assertSee('role="combobox"');
        $result->assertSee(lang('Admin.search.trigger'));
        $result->assertSee(lang('Catalog.admin.products.new'));

        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $limited = $this->actingAs($user)->get('admin');
        $limited->assertOK();
        $limited->assertDontSee(lang('Catalog.admin.products.new'));
    }

    private function invoiceRecord(string $number): int
    {
        $orderId = (int) $this->grabFromDatabase('orders', 'id', ['number' => '2026000042']);

        $this->db->table('invoices')->insert([
            'order_id'            => $orderId,
            'number'              => $number,
            'type'                => 'invoice',
            'issued_at'           => '2026-11-20 10:00:00',
            'taxable_supply_date' => '2026-11-20',
            'due_date'            => '2026-12-04',
            'total_gross'         => 2500,
            'data'                => '{}',
        ]);

        return (int) $this->db->insertID();
    }

    private function customerRecords(): void
    {
        $orderId    = $this->insertOrderRow('jana@example.com');
        $customerId = (int) $this->grabFromDatabase('orders', 'customer_id', ['id' => $orderId]);

        $this->db->table('orders')->where('id', $orderId)->update(['number' => '2026000042']);
        $this->db->table('customers')->where('id', $customerId)->update(['first_name' => 'Jana', 'last_name' => 'Nováková']);
    }
}
