<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Libraries\ProductExtensionRegistry;
use stdClass;
use Tests\Support\Catalog\FakeGiftWrapExtension;
use Tests\Support\Catalog\FakeProductExtension;
use UnexpectedValueException;

/**
 * The registry of product extensions (Catalog::$productExtensions).
 *
 * @internal
 */
final class ProductExtensionRegistryTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        FakeProductExtension::reset();
    }

    protected function tearDown(): void
    {
        FakeProductExtension::reset();
        Services::resetSingle('productExtensions');

        parent::tearDown();
    }

    public function testTheServiceResolvesTheConfiguredExtensions(): void
    {
        Services::resetSingle('productExtensions');

        // The platform registers none of its own; packages add theirs
        $this->assertInstanceOf(ProductExtensionRegistry::class, service('productExtensions'));
        $this->assertCount(count(config(Catalog::class)->productExtensions), service('productExtensions')->all());
        $this->assertNull(service('productExtensions')->get('missing'));
    }

    public function testExtensionsAreKeyedAndSortedByOrder(): void
    {
        $registry = $this->registry([
            ['class' => FakeGiftWrapExtension::class, 'order' => 20],
            ['class' => FakeProductExtension::class, 'order' => 10],
        ]);

        $this->assertSame(['fake', 'gift_wrap'], array_keys($registry->all()));
        $this->assertSame(['fake_motto', 'gift_wrap'], array_keys($registry->rules()));
    }

    public function testAClassThatIsNoExtensionIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->registry([stdClass::class]);
    }

    public function testEachExtensionSavesOnlyItsOwnFields(): void
    {
        $registry = $this->registry([FakeProductExtension::class]);

        $registry->save(7, ['status' => 'active', 'fake_motto' => 'Carpe diem', 'gift_wrap' => '1']);

        $this->assertSame(['fake_motto' => 'Carpe diem'], FakeProductExtension::$saved);
        $this->assertSame(['fake_motto' => 'Carpe diem'], $registry->formValues(7));
        $this->assertTrue($registry->hasErrors(['fake_motto' => 'Too long']));
        $this->assertFalse($registry->hasErrors(['status' => 'Required']));
    }

    public function testExportLeavesEmptyDataOutAndImportSkipsUnknownKeys(): void
    {
        $registry = $this->registry([FakeProductExtension::class]);

        $this->assertSame([], $registry->export(7));

        $log = $registry->import(7, ['fake' => ['motto' => 'Hi'], 'other' => ['x' => 1], 'bad' => 'text']);

        $this->assertSame(['fake' => ['motto' => 'Hi']], $registry->export(7));
        $this->assertCount(2, $log);
        $this->assertStringContainsString('extensions.other', $log[0]);
        $this->assertStringContainsString('extensions.bad', $log[1]);
        $this->assertSame(['fake' => ['motto' => 'Hi', 'personalizable' => true]], $registry->storefrontValues(7));

        $registry->duplicate(7, 8);
        $this->assertSame('Hi (copy)', FakeProductExtension::$mottos[8]);
    }

    /**
     * @param list<mixed> $extensions
     */
    private function registry(array $extensions): ProductExtensionRegistry
    {
        $config                    = new Catalog();
        $config->productExtensions = $extensions;

        return new ProductExtensionRegistry($config);
    }
}
