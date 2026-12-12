<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\SampleIban;
use Tests\Support\Payments\BankAccountFixtures;

/**
 * The dashboard tells staff that an active bank transfer has no account.
 *
 * @internal
 */
final class BankAccountNoticeTest extends AdminFeatureTestCase
{
    use BankAccountFixtures;

    protected $seed = PaymentMethodSeeder::class;

    protected function tearDown(): void
    {
        $this->forgetBankAccount();

        parent::tearDown();
    }

    public function testTellsStaffWhileBankTransferHasNoAccount(): void
    {
        $this->withoutBankAccount();

        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin');

        $result->assertOK();
        $result->assertSee(lang('Payments.notice.title'));
        $result->assertSee(lang('Payments.notice.action'));
        $result->assertSee('href="' . url_to('admin-settings') . '#field-iban"');
    }

    public function testSaysNothingOnceThereIsAnAccount(): void
    {
        $superadmin = $this->userInGroup('superadmin');

        $this->useBankIban(SampleIban::generate());
        $this->actingAs($superadmin)->get('admin')->assertDontSee(lang('Payments.notice.title'));

        $this->withoutBankAccount();
        setting('Seller.iban', SampleIban::generate());
        $this->actingAs($superadmin)->get('admin')->assertDontSee(lang('Payments.notice.title'));
    }

    public function testSaysNothingWhileBankTransferIsSwitchedOff(): void
    {
        $this->withoutBankAccount();
        $this->db->table('payment_methods')->where('code', 'bank_transfer')->update(['is_active' => 0]);

        $this->actingAs($this->userInGroup('superadmin'))->get('admin')->assertDontSee(lang('Payments.notice.title'));
    }

    public function testStaffWhoCannotChangeTheSettingsAreNotTold(): void
    {
        $this->withoutBankAccount();

        $this->actingAs($this->admin())->get('admin')->assertDontSee(lang('Payments.notice.title'));
    }
}
