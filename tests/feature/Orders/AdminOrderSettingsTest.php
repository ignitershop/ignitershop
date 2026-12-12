<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * Orders › Settings: the unpaid order lifetime and the order link lifetime.
 *
 * @internal
 */
final class AdminOrderSettingsTest extends AdminFeatureTestCase
{
    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/orders/settings')->assertRedirect();

        $this->postAs($this->admin(), 'admin/orders/settings', ['unpaidOrderLifetime' => '3']);
        $this->assertSame(14, OrdersConfig::current()->unpaidOrderLifetime);
        $this->dontSeeInDatabase('settings', ['key' => 'unpaidOrderLifetime']);
    }

    public function testShowsTheDefault(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/orders/settings');

        $result->assertOK();
        $result->assertSee(lang('Orders.settings.title'));
        $this->assertStringContainsString('name="unpaidOrderLifetime"', (string) $result->response()->getBody());
        $this->assertStringContainsString('value="14"', (string) $result->response()->getBody());
    }

    public function testSuperadminSetsTheLifetime(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '5']);

        $result->assertRedirectTo(url_to('admin-order-settings'));
        $this->assertSame(5, OrdersConfig::current()->unpaidOrderLifetime);
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
    }

    public function testSuperadminSetsTheLinkLifetimeUsedForNewLinks(): void
    {
        $this->assertStringContainsString('value="90"', (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/orders/settings')->response()->getBody());

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '14', 'linkLifetimeDays' => '7']);

        $result->assertRedirectTo(url_to('admin-order-settings'));
        $this->assertSame(7, OrdersConfig::current()->linkLifetimeDays);
        $this->assertSame(7 * DAY, OrderLinks::lifetime());

        $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '14', 'linkLifetimeDays' => '']);
        $this->assertNull(OrdersConfig::current()->linkLifetimeDays);
        $this->assertNull(OrderLinks::lifetime());

        foreach (['-1', '3651', 'abc'] as $value) {
            $refused = $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '14', 'linkLifetimeDays' => $value]);

            $refused->assertOK();
            $this->assertStringContainsString('id="orders-linkLifetimeDays-error"', (string) $refused->response()->getBody());
            $this->assertNull(OrdersConfig::current()->linkLifetimeDays);
        }
    }

    public function testAnEmptyFieldTurnsItOff(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '']);

        $result->assertRedirectTo(url_to('admin-order-settings'));
        $this->assertNull(OrdersConfig::current()->unpaidOrderLifetime);
        $this->assertStringContainsString('value=""', (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/orders/settings')->response()->getBody());
    }

    public function testInvalidValuesAreRefused(): void
    {
        foreach (['-1', '366', 'abc', '1.5'] as $value) {
            $result = $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => $value]);

            $result->assertOK();
            $result->assertSee(lang('Orders.settings.formHasErrors'));
            $this->assertSame(14, OrdersConfig::current()->unpaidOrderLifetime);
        }
    }

    public function testSuperadminSetsTheDispatchTimeAndTheMadeToOrderText(): void
    {
        $this->assertNull(OrdersConfig::current()->shipWithinWorkingDays);
        $this->assertStringContainsString('name="shipWithinWorkingDays"', (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/orders/settings')->response()->getBody());

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '14', 'shipWithinWorkingDays' => '4', 'madeToOrderNote' => ' Made to order: +10 days. ']);

        $result->assertRedirectTo(url_to('admin-order-settings'));
        $this->assertSame(4, OrdersConfig::current()->shipWithinWorkingDays);
        $this->assertSame('Made to order: +10 days.', OrdersConfig::current()->madeToOrderNote);

        $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '14', 'shipWithinWorkingDays' => '', 'madeToOrderNote' => '']);
        $this->assertNull(OrdersConfig::current()->shipWithinWorkingDays);
        $this->assertSame('', OrdersConfig::current()->madeToOrderNote);
    }

    public function testInvalidDispatchSettingsAreRefused(): void
    {
        foreach ([['shipWithinWorkingDays' => '-1'], ['shipWithinWorkingDays' => '366'], ['shipWithinWorkingDays' => 'abc'], ['madeToOrderNote' => str_repeat('x', 501)]] as $input) {
            $result = $this->postAs($this->userInGroup('superadmin'), 'admin/orders/settings', ['unpaidOrderLifetime' => '14'] + $input);

            $result->assertOK();
            $result->assertSee(lang('Orders.settings.formHasErrors'));
            $this->assertNull(OrdersConfig::current()->shipWithinWorkingDays);
            $this->assertSame('', OrdersConfig::current()->madeToOrderNote);
        }
    }

    public function testAFormWithoutAFieldLeavesItAsItIs(): void
    {
        $admin = $this->userInGroup('superadmin');
        $this->postAs($admin, 'admin/orders/settings', ['unpaidOrderLifetime' => '14', 'linkLifetimeDays' => '7', 'shipWithinWorkingDays' => '3', 'madeToOrderNote' => 'Slow.']);

        // An override form that predates the dispatch fields and the link field
        $result = $this->postAs($admin, 'admin/orders/settings', ['unpaidOrderLifetime' => '10']);

        $result->assertRedirectTo(url_to('admin-order-settings'));
        $this->assertSame(10, OrdersConfig::current()->unpaidOrderLifetime);
        $this->assertSame(7, OrdersConfig::current()->linkLifetimeDays);
        $this->assertSame(3, OrdersConfig::current()->shipWithinWorkingDays);
        $this->assertSame('Slow.', OrdersConfig::current()->madeToOrderNote);
    }
}
