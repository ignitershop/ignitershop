<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use IgniterShop\Cart\Config\CartReminders;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * @internal
 */
final class AdminCartRemindersTest extends AdminFeatureTestCase
{
    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/cart-reminders')->assertRedirect();

        $this->postAs($this->admin(), 'admin/cart-reminders', $this->valid(['enabled' => '1']));
        $this->assertFalse(CartReminders::current()->enabled);
    }

    public function testRemindersAreOffByDefault(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/cart-reminders');

        $result->assertOK();
        $result->assertSee(lang('Cart.reminder.admin.title'));
        $this->assertStringNotContainsString('name="enabled" value="1" checked', (string) $result->response()->getBody());
        $this->assertStringContainsString('name="requireMarketingConsent" value="1" checked', (string) $result->response()->getBody());
    }

    public function testSuperadminTurnsThemOnAndSetsTheTiming(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/cart-reminders', $this->valid([
            'enabled' => '1', 'delayHours' => '6', 'secondReminderAfterHours' => '24', 'maxAgeHours' => '96',
        ]));

        $result->assertRedirectTo(url_to('admin-cart-reminders'));
        $config = CartReminders::current();
        $this->assertTrue($config->enabled);
        // Not posted: an unticked box
        $this->assertFalse($config->requireMarketingConsent);
        $this->assertSame(6, $config->delayHours);
        $this->assertSame(24, $config->secondReminderAfterHours);
        $this->assertSame(96, $config->maxAgeHours);
        // The rest stays the default
        $this->assertSame(config(CartReminders::class)->linkLifetimeHours, $config->linkLifetimeHours);
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
    }

    public function testTheOldestCartCannotBeYoungerThanTheDelay(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/cart-reminders', $this->valid(['enabled' => '1', 'delayHours' => '48', 'maxAgeHours' => '24']));

        $result->assertOK();
        $result->assertSee(lang('Cart.reminder.admin.maxAgeTooShort'));
        $this->assertFalse(CartReminders::current()->enabled);
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function valid(array $overrides = []): array
    {
        return [...['delayHours' => '3', 'secondReminderAfterHours' => '0', 'maxAgeHours' => '72'], ...$overrides];
    }
}
