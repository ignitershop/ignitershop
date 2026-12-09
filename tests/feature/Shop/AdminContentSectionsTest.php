<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * The "show on the site" switch of each content form section.
 *
 * @internal
 */
final class AdminContentSectionsTest extends AdminFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testAHiddenSectionIsLeftOutOfTheHomePage(): void
    {
        $content = [
            'promo1Title' => 'Prvá ponuka',
            'promo2Title' => 'Druhá ponuka',
            'bandItems'   => [['label' => 'Darčeky']],
        ];

        $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', $content)->assertRedirect();
        Services::resetSingle('settings');
        $body = (string) $this->get('/')->response()->getBody();
        $this->assertStringContainsString('Druhá ponuka', $body);
        $this->assertStringContainsString('data-home-band', $body);
        $this->assertStringContainsString('data-home-featured', $body);

        // The switch sends 0 from a hidden input, 1 when checked
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            ...$content,
            'visible' => ['hero' => '1', 'band' => '0', 'featured' => '0', 'promo1' => '1', 'promo2' => '0'],
        ]);

        $result->assertRedirectTo(url_to('admin-home-settings'));
        Services::resetSingle('settings');
        $this->assertSame(['band', 'featured', 'promo2'], setting('Home.hidden'));

        $body = (string) $this->get('/')->response()->getBody();
        $this->assertStringContainsString('Prvá ponuka', $body);
        $this->assertStringNotContainsString('Druhá ponuka', $body);
        $this->assertStringNotContainsString('data-home-band', $body);
        $this->assertStringNotContainsString('data-home-featured', $body);
        $this->assertStringContainsString('id="home-title"', $body);

        // The form shows the switches off; a save without switches keeps them
        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/home-page')->response()->getBody();
        $this->assertMatchesRegularExpression('#name="visible\[promo2\]" value="1">#', $form);
        $this->assertMatchesRegularExpression('#name="visible\[promo1\]" value="1" checked>#', $form);

        $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', $content)->assertRedirect();
        Services::resetSingle('settings');
        $this->assertSame(['band', 'featured', 'promo2'], setting('Home.hidden'));
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
    }

    public function testHidingTheHeroKeepsAHeadingForScreenReaders(): void
    {
        $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', ['heroTitle' => 'Veci s príbehom', 'visible' => ['hero' => '0']])->assertRedirect();
        Services::resetSingle('settings');

        $body = (string) $this->get('/')->response()->getBody();

        $this->assertStringNotContainsString('data-home-hero', $body);
        $this->assertStringContainsString('<h1 class="sr-only">Veci s príbehom</h1>', $body);
    }

    public function testAboutSectionsCanBeHiddenButNotTheIntroduction(): void
    {
        $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'title'    => 'O nás',
            'stats'    => [['value' => '2010', 'label' => 'rok začiatku']],
            'ctaTitle' => 'Potrebujete viac?',
            'visible'  => ['intro' => '0', 'facts' => '0'],
        ])->assertRedirect();

        Services::resetSingle('settings');
        $this->assertSame(['facts'], setting('About.hidden'));

        $page = $this->get('about');
        $page->assertOK();
        $body = (string) $page->response()->getBody();
        $this->assertStringContainsString('id="about-title"', $body);
        $this->assertStringNotContainsString('data-about-stats', $body);
        $this->assertStringContainsString('data-about-cta', $body);

        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/about-page')->response()->getBody();
        $this->assertStringNotContainsString('data-section-switch="intro"', $form);
        $this->assertStringContainsString('data-section-switch="cta"', $form);
    }

    public function testStaffWithoutSettingsPermissionCannotHideSections(): void
    {
        $this->postAs($this->admin(), 'admin/home-page', ['visible' => ['promo1' => '0']])->assertRedirect();

        Services::resetSingle('settings');
        $this->assertSame([], setting('Home.hidden'));
    }
}
