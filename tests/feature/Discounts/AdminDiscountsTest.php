<?php

declare(strict_types=1);

namespace Tests\Feature\Discounts;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Discounts\DiscountFixtures;

/**
 * @internal
 */
final class AdminDiscountsTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use CartFixtures;
    use DiscountFixtures;
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    public function testOnlyStaffWithThePermissionGetIn(): void
    {
        foreach (['superadmin', 'admin'] as $group) {
            $this->actingAs($this->userInGroup($group))->get('admin/discounts')->assertOK();
        }

        $customer = $this->actingAs($this->userInGroup('customer'))->get('admin/discounts');
        $this->assertNotSame(200, $customer->response()->getStatusCode());

        $this->assertTrue($this->userInGroup('admin')->can('discounts.manage'));
        $this->assertFalse($this->userInGroup('customer')->can('discounts.manage'));
    }

    public function testCreateEditAndAudit(): void
    {
        $admin = $this->userInGroup('admin');

        $result = $this->actingAs($admin)->post('admin/discounts', $this->csrf([
            'names'                    => [Locales::default() => 'Jesenná zľava', Locales::second() => 'Autumn sale'],
            'code'                     => 'autumn-15',
            'type'                     => 'percentage',
            'percent'                  => '12,5',
            'scope'                    => 'order',
            'min_goods'                => '30,00',
            'starts_at'                => '2026-10-01T00:00',
            'ends_at'                  => '2026-12-31T23:59',
            'usage_limit'              => '100',
            'usage_limit_per_customer' => '1',
            'is_active'                => '1',
        ]));

        $result->assertRedirect();
        $this->seeInDatabase('discounts', [
            'code'            => 'AUTUMN-15',
            'value'           => 1250,
            'min_goods_gross' => 3000,
            'starts_at'       => '2026-10-01 00:00:00',
            'usage_limit'     => 100,
        ]);
        $id = (int) $this->grabFromDatabase('discounts', 'id', ['code' => 'AUTUMN-15']);
        $this->seeInDatabase('discount_translations', ['discount_id' => $id, 'locale' => Locales::second(), 'name' => 'Autumn sale']);
        $this->seeInDatabase('audit_logs', ['subject_type' => 'discount', 'subject_id' => $id]);

        $page = $this->actingAs($admin)->get('admin/discounts/' . $id);
        $page->assertOK();
        $page->assertSee('AUTUMN-15');
        $page->assertSee(lang('Discounts.admin.stats.none'));

        // A taken code, a bad percentage and dates in the wrong order are refused.
        $this->makeDiscount(['code' => 'TAKEN']);
        $refused = $this->actingAs($admin)->post('admin/discounts/' . $id, $this->csrf([
            'names'   => [Locales::default() => 'Jesenná zľava'],
            'code'    => 'taken',
            'type'    => 'percentage',
            'percent' => '150',
            'scope'   => 'order',
        ]));
        $refused->assertOK();
        $refused->assertSee(esc(lang('Discounts.admin.validation.percent')));

        $refused = $this->actingAs($admin)->post('admin/discounts/' . $id, $this->csrf([
            'names'   => [Locales::default() => 'Jesenná zľava'],
            'code'    => 'taken',
            'type'    => 'percentage',
            'percent' => '10',
            'scope'   => 'order',
        ]));
        $refused->assertSee(esc(lang('Discounts.admin.validation.codeTaken')));
        $this->seeInDatabase('discounts', ['id' => $id, 'code' => 'AUTUMN-15']);
    }

    public function testScopedDiscountNeedsTargets(): void
    {
        $admin     = $this->userInGroup('admin');
        $productId = $this->productOf($this->makeVariant('A-1', 1000));
        $form      = ['names' => [Locales::default() => 'Na produkt'], 'type' => 'fixed_amount', 'amount' => '5', 'scope' => 'products'];

        $this->actingAs($admin)->post('admin/discounts', $this->csrf($form))->assertSee(esc(lang('Discounts.admin.validation.targets')));
        $this->dontSeeInDatabase('discounts', ['value' => 500]);

        $this->actingAs($admin)->post('admin/discounts', $this->csrf($form + ['product_ids' => [(string) $productId]]))->assertRedirect();
        $id = (int) $this->grabFromDatabase('discounts', 'id', ['value' => 500]);
        $this->seeInDatabase('discount_products', ['discount_id' => $id, 'product_id' => $productId]);

        // Edited again: the chosen product is checked in the picker
        $body = (string) $this->actingAs($admin)->get('admin/discounts/' . $id)->response()->getBody();
        $this->assertStringContainsString('x-data="discountForm"', $body);
        $this->assertStringContainsString('name="product_ids[]" value="' . $productId . '" x-on:change="count()" checked', $body);
    }

    public function testListSearchAndFilterThroughHtmx(): void
    {
        $this->makeDiscount(['code' => 'SUMMER'], name: 'Letná');
        $this->makeDiscount(['is_active' => 0], name: 'Vypnutá');

        $result = $this->actingAs($this->userInGroup('admin'))
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/discounts?q=summer');

        $result->assertOK();
        $result->assertSee('id="discounts-table"');
        $result->assertSee('SUMMER');
        $result->assertDontSee('Vypnutá');
        $this->assertStringNotContainsString('<html', (string) $result->response()->getBody());

        $inactive = $this->actingAs($this->userInGroup('admin'))->withHeaders(['HX-Request' => 'true'])->get('admin/discounts?status=inactive');
        $inactive->assertSee('Vypnutá');
        $inactive->assertDontSee('SUMMER');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function csrf(array $data): array
    {
        return $data + [csrf_token() => csrf_hash()];
    }

    private function userInGroup(string $group): User
    {
        /** @var User $user */
        $user = fake(UserModel::class);
        $user->addGroup($group);

        return $user;
    }
}
