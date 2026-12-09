<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * Texts of the home and about page in another language than the default
 * one, stored in the settings context `lang:<locale>`.
 *
 * @internal
 */
final class AdminContentTranslationsTest extends AdminFeatureTestCase
{
    private string $other = '';

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        $this->other = ShopLocales::prefixed()[0] ?? '';

        if ($this->other === '') {
            $this->markTestSkipped('The app supports one language only.');
        }
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testWithOneLanguageThereAreNoLanguageTabs(): void
    {
        $this->disableOther();
        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/home-page')->response()->getBody();

        $this->assertStringNotContainsString('data-content-languages', $form);

        // Asking for a language that is off shows the main form
        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/home-page?lang=' . $this->other)->response()->getBody();
        $this->assertStringContainsString('name="heroImage1"', $form);
        $this->assertStringNotContainsString('name="locale"', $form);
    }

    public function testTheTranslationFormHasOnlyTheTexts(): void
    {
        $this->enableOther();
        service('settings')->set('Home.heroTitle', 'Ručne robené');

        $main = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/home-page')->response()->getBody();
        $this->assertStringContainsString('data-content-languages', $main);
        $this->assertStringContainsString('href="' . esc(url_to('admin-home-settings') . '?lang=' . $this->other, 'attr') . '"', $main);

        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/home-page?lang=' . $this->other)->response()->getBody();

        $this->assertStringContainsString('name="locale" value="' . esc($this->other, 'attr') . '"', $form);
        $this->assertStringContainsString('name="heroTitle" value=""', $form);
        // The default language's text is the placeholder
        $this->assertStringContainsString('placeholder="' . esc('Ručne robené', 'attr') . '"', $form);
        $this->assertStringContainsString('name="' . esc('bandItems[0][label]', 'attr') . '"', $form);
        // Pictures, links, shared rows and the switches belong to the main form
        $this->assertStringNotContainsString('name="heroImage1"', $form);
        $this->assertStringNotContainsString('name="heroPrimaryUrl"', $form);
        $this->assertStringNotContainsString('instagramPosts', $form);
        $this->assertStringNotContainsString('data-section-switch', $form);
    }

    public function testTheStorefrontShowsTheTranslationAndFallsBackWhenItIsEmpty(): void
    {
        $this->enableOther();

        $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            'heroTitle'   => 'Ručne robené',
            'heroText'    => 'Darčeky z dielne.',
            'promo1Title' => 'Služba',
            'bandItems'   => [['label' => 'Darčeky']],
        ])->assertRedirect();

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            'locale'         => $this->other,
            'heroTitle'      => 'New season',
            'heroText'       => '',
            'bandItems'      => [['label' => 'Gifts'], ['label' => 'Toys']],
            'heroImage1'     => 'assets/should-not-be-saved.jpg',
            'instagramPosts' => [['image' => 'assets/ig/1.jpg', 'url' => 'https://www.instagram.com/p/X/']],
        ]);

        $result->assertRedirectTo(url_to('admin-home-settings') . '?lang=' . $this->other);
        Services::resetSingle('settings');
        $settings = service('settings');
        $this->assertSame('Ručne robené', $settings->get('Home.heroTitle'));
        $this->assertSame('New season', $settings->get('Home.heroTitle', 'lang:' . $this->other));
        $this->assertSame("Gifts\nToys", $settings->get('Home.bandItems', 'lang:' . $this->other));
        $this->assertSame('', $settings->get('Home.heroImage1'));
        $this->assertSame('', $settings->get('Home.instagramPosts'));
        $this->assertSame(0, $this->db->table('settings')->where('context', 'lang:' . $this->other)->where('key', 'heroText')->countAllResults());

        $other = (string) $this->get($this->other . '/')->response()->getBody();
        $this->assertMatchesRegularExpression('#<h1 id="home-title"[^>]*>\s*New season#', $other);
        $this->assertStringContainsString('Darčeky z dielne.', $other);
        $this->assertStringContainsString('Služba', $other);
        $this->assertStringContainsString('Toys', $other);
        $this->assertStringNotContainsString('Darčeky</li>', $other);

        $default = (string) $this->get('/')->response()->getBody();
        $this->assertMatchesRegularExpression('#<h1 id="home-title"[^>]*>\s*Ručne robené#', $default);
        $this->assertStringNotContainsString('New season', $default);

        // Emptying the translation brings the default text back
        $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', ['locale' => $this->other, 'heroTitle' => ''])->assertRedirect();
        Services::resetSingle('settings');
        $this->assertMatchesRegularExpression('#<h1 id="home-title"[^>]*>\s*Ručne robené#', (string) $this->get($this->other . '/')->response()->getBody());
    }

    public function testTheAboutPageInTheOtherLanguage(): void
    {
        $this->enableOther();

        $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'title' => 'O nás',
            'text'  => 'Prvý odsek.',
            'steps' => [['title' => 'Navrhneme', 'text' => 'Tvar.']],
        ])->assertRedirect();
        $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'locale' => $this->other,
            'title'  => 'About us',
            'steps'  => [['title' => 'We design', 'text' => 'The shape | and more.']],
        ])->assertOK();

        // The refused row kept nothing; a valid one is saved
        $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'locale' => $this->other,
            'title'  => 'About us',
            'steps'  => [['title' => 'We design', 'text' => 'The shape.']],
        ])->assertRedirect();
        Services::resetSingle('settings');

        $page = $this->get($this->other . '/about');
        $page->assertOK();
        $body = (string) $page->response()->getBody();
        $this->assertStringContainsString('About us', $body);
        $this->assertStringContainsString('We design', $body);
        $this->assertStringContainsString('Prvý odsek.', $body);
        $this->assertStringNotContainsString('Navrhneme', $body);

        $this->assertStringContainsString('Navrhneme', (string) $this->get('about')->response()->getBody());
    }

    public function testATranslationOfALanguageThatIsOffIsNotSaved(): void
    {
        $this->disableOther();
        service('settings')->set('Home.heroTitle', 'Ručne robené');

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', ['locale' => $this->other, 'heroTitle' => 'New season']);

        $result->assertRedirectTo(url_to('admin-home-settings'));
        $result->assertSessionHas('error', lang('Shop.admin.languageOff'));
        Services::resetSingle('settings');
        $this->assertSame('Ručne robené', setting('Home.heroTitle'));
        $this->assertSame('Ručne robené', service('settings')->get('Home.heroTitle', 'lang:' . $this->other));
    }

    public function testStaffWithoutSettingsPermissionCannotTranslate(): void
    {
        $this->enableOther();

        $this->actingAs($this->admin())->get('admin/home-page?lang=' . $this->other)->assertRedirect();
        $this->postAs($this->admin(), 'admin/about-page', ['locale' => $this->other, 'title' => 'About us'])->assertRedirect();

        Services::resetSingle('settings');
        $this->assertSame(0, $this->db->table('settings')->where('context', 'lang:' . $this->other)->countAllResults());
    }

    private function enableOther(): void
    {
        service('settings')->set('Languages.enabled', [$this->other]);
    }

    private function disableOther(): void
    {
        service('settings')->set('Languages.enabled', []);
    }
}
