<?php

declare(strict_types=1);

namespace Tests\Feature\Languages;

use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Core\Libraries\LanguageNames;
use IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder;
use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;

/**
 * @internal
 */
final class AdminLanguagesTest extends AdminFeatureTestCase
{
    protected $seed = [ShippingMethodSeeder::class, PaymentMethodSeeder::class];

    /**
     * Only the default language, as a fresh shop.
     *
     * @var list<string>
     */
    protected ?array $shopLanguages = [];

    public function testAnAdminWithoutTheSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/settings/languages')->assertRedirect();
        $this->postAs($this->admin(), 'admin/settings/languages', ['locales' => [Locales::second()]])->assertRedirect();

        $this->assertSame([], setting('Languages.enabled'));
    }

    public function testAFreshShopRunsInTheDefaultLanguageOnly(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/settings/languages');

        $result->assertOK();
        $result->assertSee(lang('Languages.onlyDefault'));
        $body = (string) $result->response()->getBody();
        // The default language cannot be switched off, English is off
        $this->assertMatchesRegularExpression('#value="' . Locales::default() . '"\s+checked disabled#', $body);
        $this->assertMatchesRegularExpression('#value="' . Locales::second() . '"\s+aria-label#', $body);
    }

    public function testSwitchingOnALanguageShowsWhatIsLeftToTranslate(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        (new CategoryService())->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $result = $this->postAs($superadmin, 'admin/settings/languages', ['locales' => [Locales::second(), 'xx']]);

        $result->assertRedirectTo(url_to('admin-languages'));
        $result->assertSessionHas('message', lang('Languages.savedWithNew', [LanguageNames::name(Locales::second())]));
        $this->assertSame([Locales::second()], setting('Languages.enabled'));

        $page = $this->actingAs($superadmin)->get('admin/settings/languages');
        $page->assertSee(lang('Catalog.coverage.categories'));
        $page->assertSee(lang('Languages.translatedOf', [0, 1]));

        // The dashboard warns as well
        $dashboard = $this->actingAs($superadmin)->get('admin');
        $dashboard->assertSee(lang('Languages.notice.title', [LanguageNames::name(Locales::second())]));
        $dashboard->assertSee(lang('Catalog.coverage.categories') . ': 1');
    }

    public function testNoNoticeWithoutAnotherLanguageOrForStaffWhoCannotActOnIt(): void
    {
        (new CategoryService())->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $this->actingAs($this->userInGroup('superadmin'))->get('admin')
            ->assertDontSee(lang('Languages.notice.action'));

        setting('Languages.enabled', [Locales::second()]);

        // An admin without admin.settings sees no settings notice
        $this->actingAs($this->admin())->get('admin')
            ->assertDontSee(lang('Languages.notice.action'));
    }

    public function testFormsOfferOnlyTheEnabledLanguages(): void
    {
        $hats = (new CategoryService())->create([], [Locales::default() => ['name' => 'Čiapky'], Locales::second() => ['name' => 'Hats']]);

        $body = (string) $this->actingAs($this->admin())->get('admin/catalog/categories/' . $hats)->response()->getBody();

        $this->assertStringNotContainsString('translations[' . Locales::second() . ']', $body);
        $this->assertStringNotContainsString(lang('Catalog.admin.translations.add'), $body);
    }

    public function testSavingWithALanguageSwitchedOffKeepsItsTexts(): void
    {
        $id = (int) $this->grabFromDatabase('payment_methods', 'id', ['code' => 'bank_transfer']);
        $this->db->table('payment_method_translations')->where('payment_method_id', $id)->where('locale', Locales::second())->delete();
        $this->db->table('payment_method_translations')->insert(['payment_method_id' => $id, 'locale' => Locales::second(), 'name' => 'Bank transfer']);

        $this->postAs($this->userInGroup('superadmin'), 'admin/payment-methods/' . $id, [
            'code'         => 'bank_transfer',
            'driver'       => 'bank_transfer',
            'fee'          => '0',
            'position'     => '0',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => 'Prevod na účet', 'description' => '']],
        ])->assertRedirect();

        $this->seeInDatabase('payment_method_translations', ['payment_method_id' => $id, 'locale' => Locales::default(), 'name' => 'Prevod na účet']);
        $this->seeInDatabase('payment_method_translations', ['payment_method_id' => $id, 'locale' => Locales::second(), 'name' => 'Bank transfer']);
    }
}
