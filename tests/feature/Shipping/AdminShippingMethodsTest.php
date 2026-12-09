<?php

declare(strict_types=1);

namespace Tests\Feature\Shipping;

use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Drivers\Pickup;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use Tests\Support\Drivers\SideEffectClass;

/**
 * @internal
 */
final class AdminShippingMethodsTest extends AdminFeatureTestCase
{
    protected $seed = ShippingMethodSeeder::class;

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/shipping-methods');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/shipping-methods')->assertRedirect();

        $this->postAs($this->admin(), 'admin/shipping-methods/' . $this->courierId(), $this->valid(['price' => '9,90']))->assertRedirect();
        $this->seeInDatabase('shipping_methods', ['code' => 'courier', 'price_gross' => 490]);
    }

    public function testSuperadminSeesTheListAndTheForm(): void
    {
        $superadmin = $this->userInGroup('superadmin');

        $list = $this->actingAs($superadmin)->get('admin/shipping-methods');
        $list->assertOK();
        $list->assertSee(lang('Shipping.seed.courier.name'));
        $list->assertSee(lang('Shipping.seed.pickup.name'));
        $list->assertSee(lang('Shipping.drivers.flatRate'));
        // Both screens are in the "More" menu for a superadmin.
        $list->assertSee((string) route_to('admin-shipping-methods'));
        $list->assertSee((string) route_to('admin-payment-methods'));

        $form = $this->actingAs($superadmin)->get('admin/shipping-methods/' . $this->courierId());
        $form->assertOK();
        $form->assertSee('value="4,90"');
        $form->assertSee('value="60,00"');
        $form->assertSee('value="SK"');
        $form->assertSee('id="field-max-weight-kg"');
        $body = (string) $form->response()->getBody();
        $this->assertStringContainsString('<option value="pickup">' . lang('Shipping.drivers.pickup') . '</option>', $body);
        $this->assertStringContainsString('<option value="flat_rate" selected>', $body);
    }

    public function testSuperadminEditsAMethodWithItsConstraints(): void
    {
        $id = $this->courierId();

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shipping-methods/' . $id, $this->valid([
            'price'         => '5,50',
            'free_from'     => '80',
            'min_order'     => '10,00',
            'max_order'     => '1 500',
            'max_weight_kg' => '31,5',
            'countries'     => 'sk, cz;SK',
            'tracking_url'  => 'https://tracking.example.com/?id={number}',
            'position'      => '3',
            'translations'  => [
                Locales::default() => ['name' => 'Kuriér DPD', 'description' => 'Do 2 dní.'],
                Locales::second()  => ['name' => '', 'description' => ''],
            ],
        ]));

        $result->assertRedirectTo(url_to('admin-shipping-method-edit', $id));
        $result->assertSessionHas('message', lang('Shipping.admin.updated'));
        $this->seeInDatabase('shipping_methods', [
            'id'              => $id,
            'code'            => 'courier',
            'price_gross'     => 550,
            'free_from_gross' => 8000,
            'min_order_gross' => 1000,
            'max_order_gross' => 150000,
            'max_weight_g'    => 31500,
            'position'        => 3,
        ]);
        $this->assertSame(['SK', 'CZ'], json_decode((string) $this->grabFromDatabase('shipping_methods', 'countries', ['id' => $id]), true));
        $this->assertSame(['tracking_url' => 'https://tracking.example.com/?id={number}'], json_decode((string) $this->grabFromDatabase('shipping_methods', 'config', ['id' => $id]), true));
        $this->seeInDatabase('shipping_method_translations', ['shipping_method_id' => $id, 'locale' => Locales::default(), 'name' => 'Kuriér DPD']);
        // An English name left empty drops the English translation.
        $this->dontSeeInDatabase('shipping_method_translations', ['shipping_method_id' => $id, 'locale' => Locales::second()]);

        // Every change is in the audit log, translations against the method.
        $this->seeInDatabase('audit_logs', ['action' => 'shipping_method.updated', 'subject_type' => 'shipping_method', 'subject_id' => $id]);
        $changes = array_column($this->db->table('audit_logs')->where('subject_type', 'shipping_method')->get()->getResultArray(), 'changes');
        $this->assertStringContainsString('price_gross', implode(' ', $changes));
        $this->assertStringContainsString('name (' . Locales::default() . ')', implode(' ', $changes));
    }

    public function testSuperadminCreatesAMethodAndTheShopOffersIt(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shipping-methods', $this->valid([
            'code'         => 'showroom',
            'driver'       => Pickup::CODE,
            'price'        => '0',
            'translations' => [
                Locales::default() => ['name' => 'Vyzdvihnutie v dielni', 'description' => ''],
                Locales::second()  => ['name' => 'Workshop pickup', 'description' => 'By arrangement.'],
            ],
        ]));

        $id = (int) $this->grabFromDatabase('shipping_methods', 'id', ['code' => 'showroom']);
        $result->assertRedirectTo(url_to('admin-shipping-method-edit', $id));
        $this->seeInDatabase('shipping_methods', ['code' => 'showroom', 'driver' => Pickup::CODE, 'is_active' => 1]);
        $this->seeInDatabase('shipping_method_translations', ['shipping_method_id' => $id, 'locale' => Locales::second(), 'name' => 'Workshop pickup', 'description' => 'By arrangement.']);
        $this->seeInDatabase('audit_logs', ['action' => 'shipping_method.created', 'subject_id' => $id]);
    }

    public function testOnlyWhitelistedDriversAreAccepted(): void
    {
        $superadmin = $this->userInGroup('superadmin');

        foreach ([SideEffectClass::class, 'IgniterShop\Shipping\Contracts\ShippingDriverInterface', 'stdClass', '', FlatRate::class, 'bank_transfer'] as $driver) {
            $result = $this->postAs($superadmin, 'admin/shipping-methods/' . $this->courierId(), $this->valid(['driver' => $driver]));

            $result->assertOK();
            $result->assertSee(lang('Shipping.admin.formHasErrors'));
        }

        $this->seeInDatabase('shipping_methods', ['code' => 'courier', 'driver' => FlatRate::CODE]);
        $this->seeNumRecords(0, 'audit_logs', ['subject_type' => 'shipping_method']);
    }

    public function testTheWeightIsShownInKilograms(): void
    {
        $this->db->table('shipping_methods')->where('code', 'courier')->update(['max_weight_g' => 1250]);

        $this->actingAs($this->userInGroup('superadmin'))
            ->get('admin/shipping-methods/' . $this->courierId())
            ->assertSee('value="1,25"');
    }

    public function testAnUnregisteredDriverIsKeptButNeverChanged(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $id         = $this->courierId();
        $this->db->table('shipping_methods')->where('id', $id)->update(['driver' => 'retired_courier']);

        $form = $this->actingAs($superadmin)->get('admin/shipping-methods/' . $id);
        $body = (string) $form->response()->getBody();
        $this->assertStringContainsString('value="retired_courier" disabled', $body);
        $this->assertStringNotContainsString('<select class="form-select" id="field-driver"', $body);
        $form->assertSee(lang('Shipping.admin.driverNotAllowed'));

        // Switching it to a whitelisted driver is refused as well.
        $result = $this->postAs($superadmin, 'admin/shipping-methods/' . $id, $this->valid(['driver' => FlatRate::CODE]));
        $result->assertOK();
        $result->assertSee(lang('Shipping.admin.validation.driverLocked'));
        $this->seeInDatabase('shipping_methods', ['id' => $id, 'driver' => 'retired_courier']);

        // The rest of the method can still be edited.
        $this->postAs($superadmin, 'admin/shipping-methods/' . $id, $this->valid(['driver' => 'retired_courier', 'price' => '6']))->assertRedirect();
        $this->seeInDatabase('shipping_methods', ['id' => $id, 'driver' => 'retired_courier', 'price_gross' => 600]);
    }

    public function testInvalidInputIsRefused(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $cases      = [
            ['price' => '-1'],
            ['price' => '4.999'],
            ['free_from' => 'zadarmo'],
            ['min_order' => '100', 'max_order' => '50'],
            ['countries' => 'Slovensko'],
            ['max_weight_kg' => '1,2345'],
            ['max_weight_kg' => '-2'],
            ['max_weight_kg' => '1 000 000'],
            ['tracking_url' => 'http://tracking.example.com/?id={number}'],
            ['tracking_url' => 'https://tracking.example.com/'],
            ['translations' => [Locales::default() => ['name' => ''], Locales::second() => ['name' => 'Courier']]],
        ];

        foreach ($cases as $case) {
            $result = $this->postAs($superadmin, 'admin/shipping-methods/' . $this->courierId(), $this->valid($case));

            $result->assertOK();
            $result->assertSee(lang('Shipping.admin.formHasErrors'));
        }

        $this->seeInDatabase('shipping_methods', ['code' => 'courier', 'price_gross' => 490, 'free_from_gross' => 6000, 'min_order_gross' => null, 'config' => null]);
    }

    public function testTheCodeIsCheckedOnCreateAndNeverChanges(): void
    {
        $superadmin = $this->userInGroup('superadmin');

        foreach (['courier', 'Bad Code'] as $code) {
            $this->postAs($superadmin, 'admin/shipping-methods', $this->valid(['code' => $code]))->assertSee(lang('Shipping.admin.formHasErrors'));
        }

        $this->seeNumRecords(2, 'shipping_methods', []);

        $this->postAs($superadmin, 'admin/shipping-methods/' . $this->courierId(), $this->valid(['code' => 'renamed']))->assertRedirect();
        $this->seeInDatabase('shipping_methods', ['id' => $this->courierId(), 'code' => 'courier']);
    }

    public function testAnEmptyCodeIsMadeFromTheNameAndKeptOnEdit(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $named      = static fn (string $name): array => [Locales::default() => ['name' => $name, 'description' => '']];

        $this->postAs($superadmin, 'admin/shipping-methods', $this->valid(['code' => '', 'translations' => $named('Osobný odber v dielni')]))->assertRedirect();
        $this->postAs($superadmin, 'admin/shipping-methods', $this->valid(['code' => '', 'translations' => $named('Osobný odber v dielni')]))->assertRedirect();

        $this->seeInDatabase('shipping_methods', ['code' => 'osobny_odber_v_dielni']);
        $this->seeInDatabase('shipping_methods', ['code' => 'osobny_odber_v_dielni_2']);

        // A new name never changes the code: carts, orders and payment rules refer to it
        $id = (int) $this->grabFromDatabase('shipping_methods', 'id', ['code' => 'osobny_odber_v_dielni']);
        $this->postAs($superadmin, 'admin/shipping-methods/' . $id, $this->valid(['code' => '', 'translations' => $named('Výdajné miesto')]))->assertRedirect();
        $this->seeInDatabase('shipping_methods', ['id' => $id, 'code' => 'osobny_odber_v_dielni']);
    }

    public function testDeactivatingHidesTheMethodFromTheShop(): void
    {
        $this->postAs($this->userInGroup('superadmin'), 'admin/shipping-methods/' . $this->courierId(), $this->valid(['is_active' => '0']))->assertRedirect();

        $this->seeInDatabase('shipping_methods', ['code' => 'courier', 'is_active' => 0]);
    }

    public function testUnknownMethodIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->userInGroup('superadmin'))->get('admin/shipping-methods/999999');
    }

    private function courierId(): int
    {
        return (int) $this->grabFromDatabase('shipping_methods', 'id', ['code' => 'courier']);
    }

    /**
     * The courier as the form posts it, with overrides.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return array_merge([
            'code'          => 'parcel',
            'driver'        => FlatRate::CODE,
            'price'         => '4,90',
            'free_from'     => '60,00',
            'min_order'     => '',
            'max_order'     => '',
            'max_weight_kg' => '',
            'countries'     => 'SK',
            'tracking_url'  => '',
            'position'      => '1',
            'is_active'     => '1',
            'translations'  => [
                Locales::default() => ['name' => 'Kuriér', 'description' => 'Doručenie kuriérom.'],
                Locales::second()  => ['name' => 'Courier', 'description' => 'Delivery to your address.'],
            ],
        ], $overrides);
    }
}
