<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use IgniterShop\Audit\Entities\AuditLog;
use IgniterShop\Audit\Models\AuditLogModel;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\SampleIban;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * The admin write paths leave audit log entries.
 *
 * @internal
 */
final class AuditWiringTest extends AdminFeatureTestCase
{
    use OrderFixtures;

    protected $seed = TaxRatesSeeder::class;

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

    public function testWritesWithoutASignedInUserAreNotLogged(): void
    {
        $this->createProduct();

        $this->assertSame([], $this->entries());
    }

    public function testProductCreationIsLoggedForTheAdmin(): void
    {
        $admin = $this->admin();
        auth()->login($admin);

        $productId = $this->createProduct();

        $created = $this->entry('product.created');
        $this->assertSame($productId, $created->subject_id);
        $this->assertSame((int) $admin->id, $created->user_id);

        // The translation is logged against its product
        $translation = $this->entry('product.updated');
        $this->assertSame($productId, $translation->subject_id);
        $this->assertSame(['from' => null, 'to' => 'Tričko'], self::sortedKeys($translation->changes['name (' . Locales::default() . ')']));

        $this->assertSame('product_variant', $this->entry('product_variant.created')->subject_type);
    }

    public function testPriceChangeInTheAdminIsLogged(): void
    {
        $productId = $this->createProduct();
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TRICKO-1']);
        $admin     = $this->admin();

        $this->postAs($admin, 'admin/catalog/products/' . $productId . '/variants/' . $variantId, [
            'sku'             => 'TRICKO-1',
            'price'           => '19,90',
            'stock_on_hand'   => '4',
            'track_stock'     => '1',
            'allow_backorder' => '0',
            'weight_g'        => '180',
            'position'        => '0',
        ])->assertRedirect();

        $entry = $this->entry('product_variant.updated');
        $this->assertSame($variantId, $entry->subject_id);
        $this->assertSame((int) $admin->id, $entry->user_id);
        $this->assertSame(['from' => '2490', 'to' => 1990], self::sortedKeys($entry->changes['price_gross']));
        $this->assertArrayNotHasKey('updated_at', $entry->changes);
    }

    public function testPagePublishingIsLogged(): void
    {
        $pageId = (new PageService())->create([], [Locales::default() => ['title' => 'Kontakt', 'body' => 'Napíšte nám']]);

        $this->postAs($this->admin(), 'admin/pages/' . $pageId . '/publish')->assertRedirect();

        $entry = $this->entry('page.updated');
        $this->assertSame($pageId, $entry->subject_id);
        $this->assertSame(['from' => '0', 'to' => 1], self::sortedKeys($entry->changes['is_published']));
    }

    public function testOrderStatusChangeIsLogged(): void
    {
        $orderId = $this->insertOrderRow();
        $admin   = $this->admin();

        $this->postAs($admin, 'admin/orders/' . $orderId . '/status', ['status' => 'processing'])->assertRedirect();

        $entry = $this->entry('order.status');
        $this->assertSame($orderId, $entry->subject_id);
        $this->assertSame((int) $admin->id, $entry->user_id);
        $this->assertSame(['status' => ['from' => 'pending', 'to' => 'processing']], self::sortedKeys($entry->changes ?? []));
    }

    public function testSettingsChangeIsLogged(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        auth()->login($superadmin);

        $iban     = SampleIban::generate();
        $settings = new SellerSettings();
        $settings->save(['iban' => $iban]);

        $entry = $this->entry('settings.updated');
        $this->assertSame('settings', $entry->subject_type);
        $this->assertSame($iban, $entry->changes['Seller.iban']['to']);
        $this->assertCount(1, $entry->changes);
    }

    public function testStaffLoginsAndLogoutsAreLoggedButNotCustomers(): void
    {
        $admin    = $this->admin();
        $customer = $this->userInGroup('customer');

        Events::trigger('login', $admin);
        Events::trigger('logout', $admin);
        Events::trigger('login', $customer);

        $this->assertSame((int) $admin->id, $this->entry('user.login')->user_id);
        $this->assertSame((int) $admin->id, $this->entry('user.logout')->subject_id);
        $this->assertCount(2, $this->entries());
    }

    public function testSecretsNeverReachTheLog(): void
    {
        auth()->login($this->admin());

        (new AuditLogger())->log('user.test', 'user', 1, [
            'password_hash' => ['from' => 'old-hash', 'to' => 'new-hash'],
            'api_token'     => ['from' => null, 'to' => 'tok_123'],
            'iban'          => ['from' => null, 'to' => 'DE89'],
        ]);

        $raw = (string) $this->grabFromDatabase('audit_logs', 'changes', ['action' => 'user.test']);

        $this->assertStringNotContainsString('hash"', str_replace('password_hash"', '', $raw));
        $this->assertStringNotContainsString('new-hash', $raw);
        $this->assertStringNotContainsString('tok_123', $raw);
        $this->assertStringContainsString('DE89', $raw);
        $this->assertSame(AuditLogger::REDACTED, $this->entry('user.test')->changes['password_hash']['to']);
    }

    private function createProduct(): int
    {
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);

        return (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Tričko']], ['sku' => 'TRICKO-1', 'price_gross' => 2490]);
    }

    private function entry(string $action): AuditLog
    {
        $entry = model(AuditLogModel::class, false)->where('action', $action)->orderBy('id', 'DESC')->first();

        $this->assertInstanceOf(AuditLog::class, $entry, 'No audit entry ' . $action);

        return $entry;
    }

    /**
     * @return list<AuditLog>
     */
    private function entries(): array
    {
        return model(AuditLogModel::class, false)->findAll();
    }
}
