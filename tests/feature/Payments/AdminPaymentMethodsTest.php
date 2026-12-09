<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Drivers\CashOnDelivery;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use Tests\Support\Drivers\SideEffectClass;

/**
 * @internal
 */
final class AdminPaymentMethodsTest extends AdminFeatureTestCase
{
    protected $seed = [ShippingMethodSeeder::class, PaymentMethodSeeder::class];

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/payment-methods');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/payment-methods')->assertRedirect();

        $this->postAs($this->admin(), 'admin/payment-methods/' . $this->codId(), $this->valid(['fee' => '9,90']))->assertRedirect();
        $this->seeInDatabase('payment_methods', ['code' => 'cash_on_delivery', 'fee_gross' => 150]);
    }

    public function testSuperadminSeesTheListAndTheForm(): void
    {
        $superadmin = $this->userInGroup('superadmin');

        $list = $this->actingAs($superadmin)->get('admin/payment-methods');
        $list->assertOK();
        $list->assertSee(lang('Payments.seed.cashOnDelivery.name'));
        $list->assertSee(lang('Shipping.seed.courier.name'));
        $list->assertSee(lang('Payments.admin.allShipping'));

        $form = $this->actingAs($superadmin)->get('admin/payment-methods/' . $this->codId());
        $form->assertOK();
        $form->assertSee('value="1,50"');
        $body = (string) $form->response()->getBody();
        $this->assertStringContainsString('name="allowed_shipping_codes[]" value="courier" checked', $body);
        $this->assertStringContainsString('name="allowed_shipping_codes[]" value="pickup" aria-describedby="field-allowed-shipping-hint">', $body);
        $this->assertStringContainsString('<option value="cash_on_delivery" selected>' . lang('Payments.drivers.cashOnDelivery') . '</option>', $body);
        $this->assertStringContainsString('<option value="bank_transfer">', $body);
    }

    public function testSuperadminAllowsCashOnDeliveryWithEveryShipping(): void
    {
        $id = $this->codId();

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/payment-methods/' . $id, $this->valid(['fee' => '2', 'restrict_shipping' => '0']));

        $result->assertRedirectTo(url_to('admin-payment-method-edit', $id));
        $result->assertSessionHas('message', lang('Payments.admin.updated'));
        $this->seeInDatabase('payment_methods', ['id' => $id, 'fee_gross' => 200, 'allowed_shipping_codes' => null]);
        $this->assertInstanceOf(PaymentOption::class, (new PaymentService())->find('cash_on_delivery', 'pickup'));
        $this->seeInDatabase('audit_logs', ['action' => 'payment_method.updated', 'subject_type' => 'payment_method', 'subject_id' => $id]);
    }

    public function testSuperadminRestrictsBankTransferToPickup(): void
    {
        $id = (int) $this->grabFromDatabase('payment_methods', 'id', ['code' => 'bank_transfer']);

        $this->postAs($this->userInGroup('superadmin'), 'admin/payment-methods/' . $id, $this->valid([
            'driver'                 => BankTransfer::CODE,
            'fee'                    => '0',
            'allowed_shipping_codes' => ['pickup'],
            'translations'           => [Locales::default() => ['name' => 'Prevod', 'description' => ''], Locales::second() => ['name' => 'Transfer', 'description' => '']],
        ]))->assertRedirect();

        $this->assertSame(['pickup'], json_decode((string) $this->grabFromDatabase('payment_methods', 'allowed_shipping_codes', ['id' => $id]), true));
        $service = new PaymentService();
        $this->assertNull($service->find('bank_transfer', 'courier'));
        $this->assertInstanceOf(PaymentOption::class, $service->find('bank_transfer', 'pickup'));
    }

    public function testSuperadminCreatesAMethod(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/payment-methods', $this->valid([
            'code'                   => 'card_on_pickup',
            'allowed_shipping_codes' => ['pickup'],
            'is_active'              => '0',
        ]));

        $id = (int) $this->grabFromDatabase('payment_methods', 'id', ['code' => 'card_on_pickup']);
        $result->assertRedirectTo(url_to('admin-payment-method-edit', $id));
        $this->seeInDatabase('payment_methods', ['id' => $id, 'is_active' => 0, 'driver' => CashOnDelivery::CODE]);
        $this->seeInDatabase('payment_method_translations', ['payment_method_id' => $id, 'locale' => Locales::default(), 'name' => 'Dobierka']);
        $this->seeInDatabase('audit_logs', ['action' => 'payment_method.created', 'subject_id' => $id]);
    }

    public function testAnEmptyCodeIsMadeFromTheNameAndKeptOnEdit(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $named      = static fn (string $name): array => [Locales::default() => ['name' => $name, 'description' => '']];

        $this->postAs($superadmin, 'admin/payment-methods', $this->valid(['code' => '', 'translations' => $named('Platba kartou pri odbere')]))->assertRedirect();
        $this->postAs($superadmin, 'admin/payment-methods', $this->valid(['code' => '', 'translations' => $named('Platba kartou pri odbere')]))->assertRedirect();

        $this->seeInDatabase('payment_methods', ['code' => 'platba_kartou_pri_odbere']);
        $this->seeInDatabase('payment_methods', ['code' => 'platba_kartou_pri_odbere_2']);

        // A new name never changes the code: carts and orders refer to it
        $id = (int) $this->grabFromDatabase('payment_methods', 'id', ['code' => 'platba_kartou_pri_odbere']);
        $this->postAs($superadmin, 'admin/payment-methods/' . $id, $this->valid(['code' => '', 'translations' => $named('Karta')]))->assertRedirect();
        $this->seeInDatabase('payment_methods', ['id' => $id, 'code' => 'platba_kartou_pri_odbere']);
    }

    public function testAnUnregisteredDriverIsKeptButNeverChanged(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $id         = $this->codId();
        $this->db->table('payment_methods')->where('id', $id)->update(['driver' => 'retired_gateway']);

        $form = $this->actingAs($superadmin)->get('admin/payment-methods/' . $id);
        $this->assertStringContainsString('value="retired_gateway" disabled', (string) $form->response()->getBody());

        $result = $this->postAs($superadmin, 'admin/payment-methods/' . $id, $this->valid(['driver' => CashOnDelivery::CODE]));
        $result->assertOK();
        $result->assertSee(lang('Payments.admin.validation.driverLocked'));
        $this->seeInDatabase('payment_methods', ['id' => $id, 'driver' => 'retired_gateway', 'fee_gross' => 150]);

        $this->postAs($superadmin, 'admin/payment-methods/' . $id, $this->valid(['driver' => 'retired_gateway', 'fee' => '2']))->assertRedirect();
        $this->seeInDatabase('payment_methods', ['id' => $id, 'driver' => 'retired_gateway', 'fee_gross' => 200]);
    }

    public function testANewShippingMethodIsNotAllowedForCashOnDelivery(): void
    {
        $this->postAs($this->userInGroup('superadmin'), 'admin/shipping-methods', [
            'code'         => 'parcel_locker',
            'driver'       => FlatRate::CODE,
            'price'        => '3,90',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => 'Parcel locker', 'description' => ''], Locales::second() => ['name' => '', 'description' => '']],
        ])->assertRedirect();

        $service = new PaymentService();
        $this->assertNull($service->find('cash_on_delivery', 'parcel_locker'));
        $this->assertInstanceOf(PaymentOption::class, $service->find('bank_transfer', 'parcel_locker'));
    }

    public function testOnlyWhitelistedDriversAndKnownShippingAreAccepted(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $cases      = [
            ['driver' => SideEffectClass::class],
            ['driver' => 'stdClass'],
            ['driver' => CashOnDelivery::class],
            ['driver' => 'flat_rate'],
            ['allowed_shipping_codes' => ['teleport']],
            ['allowed_shipping_codes' => []],
            ['fee' => '-1'],
            ['translations' => [Locales::default() => ['name' => ''], Locales::second() => ['name' => 'COD']]],
        ];

        foreach ($cases as $case) {
            $result = $this->postAs($superadmin, 'admin/payment-methods/' . $this->codId(), $this->valid($case));

            $result->assertOK();
            $result->assertSee(lang('Payments.admin.formHasErrors'));
        }

        $this->seeInDatabase('payment_methods', ['code' => 'cash_on_delivery', 'driver' => CashOnDelivery::CODE, 'fee_gross' => 150]);
        $this->seeNumRecords(0, 'audit_logs', ['subject_type' => 'payment_method']);
    }

    private function codId(): int
    {
        return (int) $this->grabFromDatabase('payment_methods', 'id', ['code' => 'cash_on_delivery']);
    }

    /**
     * Cash on delivery as the form posts it, with overrides.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return array_merge([
            'code'                   => 'cod',
            'driver'                 => CashOnDelivery::CODE,
            'fee'                    => '1,50',
            'position'               => '2',
            'is_active'              => '1',
            'restrict_shipping'      => '1',
            'allowed_shipping_codes' => ['courier'],
            'translations'           => [
                Locales::default() => ['name' => 'Dobierka', 'description' => 'Platba pri prevzatí.'],
                Locales::second()  => ['name' => 'Cash on delivery', 'description' => 'Pay when the parcel arrives.'],
            ],
        ], $overrides);
    }
}
