<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use CodeIgniter\Config\Services;
use IgniterShop\Settings\Config\Seller;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\SampleIban;

/**
 * @internal
 */
final class AdminSettingsTest extends AdminFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The settings service caches what it read; start from the database.
        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/settings');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/settings')->assertRedirect();

        $this->postAs($this->admin(), 'admin/settings', $this->valid(['companyName' => 'Nie']))->assertRedirect();
        $this->assertNotSame('Nie', (new SellerSettings())->get('companyName'));
    }

    public function testSuperadminSeesTheDefaults(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/settings');

        $result->assertOK();
        $result->assertSee(lang('Settings.title'));
        $result->assertSeeElement('.page-pretitle');
        $result->assertSee(lang('Admin.menu.settings'), '.page-pretitle');
        $this->assertSame(lang('Settings.menu'), lang('Settings.title'));
        $this->assertStringContainsString('value="' . esc(config(Seller::class)->companyName, 'attr') . '"', (string) $result->response()->getBody());
    }

    public function testSuperadminSavesNormalisedSettings(): void
    {
        $iban   = SampleIban::generate();
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/settings', $this->valid([
            'companyId'   => '12 345 678',
            'vatId'       => 'sk2023456789',
            'countryCode' => 'sk',
            'iban'        => strtolower(str_replace(' ', '', $iban)),
            'bic'         => 'demodeff',
        ]));

        $result->assertRedirectTo(url_to('admin-settings'));
        $result->assertSessionHas('message', lang('Settings.saved'));

        Services::resetSingle('settings');
        $this->assertSame('Demo Shop Ltd', setting('Seller.companyName'));
        $this->assertSame('12345678', setting('Seller.companyId'));
        $this->assertSame('SK2023456789', setting('Seller.vatId'));
        $this->assertSame('SK', setting('Seller.countryCode'));
        $this->assertSame($iban, setting('Seller.iban'));
        $this->assertSame('DEMODEFF', setting('Seller.bic'));
        $this->assertSame('Trade licence No. 123-45678, Riverside', setting('Seller.tradeRegisterText'));
    }

    public function testTradeRegisterTextIsLimited(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/settings', $this->valid(['tradeRegisterText' => str_repeat('x', 256)]));

        $result->assertOK();
        $result->assertSee(lang('Settings.formHasErrors'));
    }

    public function testClearingTheVatIdRestoresTheDefault(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $this->postAs($superadmin, 'admin/settings', $this->valid(['vatId' => 'SK2023456789']));
        $this->postAs($superadmin, 'admin/settings', $this->valid(['vatId' => '']));

        Services::resetSingle('settings');
        $this->assertNull(setting('Seller.vatId'));
    }

    public function testInvalidSettingsReRenderTheFormAndSaveNothing(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/settings', $this->valid([
            'companyId'   => '1',
            'taxId'       => '1',
            'vatId'       => 'CZ!',
            'zip'         => '0400',
            'countryCode' => 'XX',
            'email'       => 'not-an-email',
            'iban'        => SampleIban::invalid(SampleIban::generate(grouped: false)),
            'bic'         => 'NOPE',
        ]));

        $result->assertOK();
        $result->assertSee(lang('Settings.formHasErrors'));
        $result->assertSee(lang('Settings.validation.iban'));
        $result->assertSee(lang('Settings.validation.bic'));
        $result->assertSee(lang('Customers.validation.company_id'));
        $result->assertSee(lang('Customers.validation.tax_id'));
        $result->assertSee(lang('Customers.validation.vat_id'));
        $result->assertSee(lang('Customers.validation.country_code'));

        $this->dontSeeInDatabase('settings', ['key' => 'companyName']);
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function valid(array $overrides = []): array
    {
        return [...[
            'companyName'       => 'Demo Shop Ltd',
            'companyId'         => '12345678',
            'taxId'             => '2023456789',
            'vatId'             => '',
            'street'            => 'Main Street 1',
            'city'              => 'Riverside',
            'zip'               => '23456',
            'countryCode'       => 'SK',
            'email'             => 'obchod@example.com',
            'phone'             => '+1 202 555 0123',
            'iban'              => '',
            'bic'               => '',
            'bankBeneficiary'   => '',
            'invoiceFooter'     => 'Registered in the Demo Trade Register, entry 12345/V',
            'tradeRegisterText' => 'Trade licence No. 123-45678, Riverside',
        ], ...$overrides];
    }
}
