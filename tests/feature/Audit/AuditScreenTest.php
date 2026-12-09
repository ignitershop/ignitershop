<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * The audit log screen and the admin menu entries for staff and audit.
 *
 * @internal
 */
final class AuditScreenTest extends AdminFeatureTestCase
{
    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/audit');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testAdminIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/audit')->assertRedirect();
    }

    public function testSuperadminSeesEntriesWithTheirChanges(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        (new AuditLogger())->log('order.status', 'order', 42, AuditLogger::diff(['status' => 'pending'], ['status' => 'processing <b>']), (int) $superadmin->id);

        $result = $this->actingAs($superadmin)->get('admin/audit');

        $result->assertOK();
        $result->assertSee(lang('Audit.actions.order.status'));
        $result->assertSee('pending');
        $this->assertStringContainsString('processing &lt;b&gt;', (string) $result->getBody());
    }

    public function testFiltersBySubjectUserAndDate(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $logger     = new AuditLogger();
        $logger->log('order.status', 'order', 7, AuditLogger::diff([], ['status' => 'order-seven']), (int) $superadmin->id);
        $logger->log('page.updated', 'page', 3, AuditLogger::diff([], ['title' => 'page-three']));

        $result = $this->actingAs($superadmin)->get('admin/audit?subject_type=page&subject_id=3');
        $result->assertSee('page-three');
        $result->assertDontSee('order-seven');

        $result = $this->actingAs($superadmin)->get('admin/audit?user_id=' . $superadmin->id);
        $result->assertSee('order-seven');
        $result->assertDontSee('page-three');

        $result = $this->actingAs($superadmin)->get('admin/audit?date_to=2000-01-01');
        $result->assertSee(lang('Audit.empty'));

        // Junk filters are ignored
        $result = $this->actingAs($superadmin)->get('admin/audit?subject_type=users;drop&date_from=2026-02-31&user_id=abc');
        $result->assertOK();
        $result->assertSee('order-seven');
    }

    public function testSuperadminSeesStaffAndAuditInTheMenu(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin');

        $result->assertSee(lang('Admin.menu.settings'));
        $result->assertSeeLink(lang('Settings.menu'));
        $result->assertSeeLink(lang('Users.staff.nav'));
        $result->assertSeeLink(lang('Audit.nav'));
    }

    public function testAdminSeesNeitherStaffNorAudit(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertOK();
        $result->assertSeeLink(lang('Pages.admin.nav'));
        $result->assertDontSee(lang('Users.staff.nav'));
        $result->assertDontSee('admin/audit');
        $result->assertDontSee('admin/staff');
    }
}
