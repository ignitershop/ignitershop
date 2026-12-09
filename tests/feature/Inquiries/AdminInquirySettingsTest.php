<?php

declare(strict_types=1);

namespace Tests\Feature\Inquiries;

use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * Requests › Settings: the request budget and photo retention.
 *
 * @internal
 */
final class AdminInquirySettingsTest extends AdminFeatureTestCase
{
    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/inquiries/settings')->assertRedirect();

        $this->postAs($this->admin(), 'admin/inquiries/settings', $this->valid(['perEmailPerDay' => '9']));
        $this->assertSame(config(InquiriesConfig::class)->perEmailPerDay, InquiriesConfig::current()->perEmailPerDay);
        $this->dontSeeInDatabase('settings', ['key' => 'perEmailPerDay']);
    }

    public function testShowsTheValuesInUse(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/inquiries/settings');

        $result->assertOK();
        $result->assertSee(lang('Inquiries.settings.title'));

        foreach (['anonymousPerHour', 'anonymousPerDay', 'perEmailPerDay', 'closedPhotoDays', 'photoRetentionDays'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', (string) $result->response()->getBody());
        }
    }

    public function testSuperadminSetsTheLimits(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/inquiries/settings', [
            'anonymousPerHour'   => '5',
            'anonymousPerDay'    => '',
            'perEmailPerDay'     => '0',
            'closedPhotoDays'    => '7',
            'photoRetentionDays' => '',
        ]);

        $result->assertRedirectTo(url_to('admin-inquiry-settings'));
        $config = InquiriesConfig::current();
        $this->assertSame(5, $config->anonymousPerHour);
        $this->assertNull($config->anonymousPerDay);
        $this->assertSame(0, $config->perEmailPerDay);
        $this->assertSame(7, $config->closedPhotoDays);
        $this->assertNull($config->photoRetentionDays);
        // The rest stays the default
        $this->assertSame(config(InquiriesConfig::class)->maxPhotos, $config->maxPhotos);
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
    }

    public function testInvalidValuesAreRefused(): void
    {
        $cases = [
            ['anonymousPerHour' => '-1'],
            ['anonymousPerDay' => '100001'],
            ['perEmailPerDay' => 'x'],
            ['closedPhotoDays' => '0'],
            ['photoRetentionDays' => '3651'],
        ];

        foreach ($cases as $case) {
            $result = $this->postAs($this->userInGroup('superadmin'), 'admin/inquiries/settings', $this->valid($case));

            $result->assertOK();
            $result->assertSee(lang('Inquiries.settings.formHasErrors'));
            $this->dontSeeInDatabase('settings', ['key' => array_key_first($case)]);
        }
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function valid(array $overrides = []): array
    {
        return [...['anonymousPerHour' => '30', 'anonymousPerDay' => '100', 'perEmailPerDay' => '3', 'closedPhotoDays' => '30', 'photoRetentionDays' => '180'], ...$overrides];
    }
}
