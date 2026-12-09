<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Contracts\ShippingDriverInterface;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Drivers\Pickup;
use IgniterShop\Shipping\Exceptions\InvalidDriverException;
use IgniterShop\Shipping\Libraries\ShippingDriverFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\Support\Drivers\ShippingDriverWithArguments;
use Tests\Support\Drivers\SideEffectClass;

/**
 * @internal
 */
final class ShippingDriverFactoryTest extends CIUnitTestCase
{
    public function testBuildsRegisteredDriversByCode(): void
    {
        $factory = new ShippingDriverFactory();

        $this->assertInstanceOf(FlatRate::class, $factory->make(FlatRate::CODE));
        $this->assertInstanceOf(Pickup::class, $factory->make('pickup'));
    }

    public function testReusesInstances(): void
    {
        $factory = new ShippingDriverFactory();

        $this->assertSame($factory->make(FlatRate::CODE), $factory->make(FlatRate::CODE));
    }

    public function testFollowsTheRegistry(): void
    {
        $config          = new ShippingConfig();
        $config->drivers = ['courier' => FlatRate::class];

        $this->assertInstanceOf(FlatRate::class, (new ShippingDriverFactory($config))->make('courier'));
    }

    public function testRejectsAClassName(): void
    {
        $this->expectException(InvalidDriverException::class);

        (new ShippingDriverFactory())->make(FlatRate::class);
    }

    public function testRejectsAnUnknownCode(): void
    {
        $this->expectException(InvalidDriverException::class);

        (new ShippingDriverFactory())->make('missing');
    }

    #[DataProvider('provideRejectsRegisteredClassesThatAreNotDrivers')]
    public function testRejectsRegisteredClassesThatAreNotDrivers(string $class): void
    {
        $config          = new ShippingConfig();
        $config->drivers = ['broken' => $class];

        $this->expectException(InvalidDriverException::class);

        (new ShippingDriverFactory($config))->make('broken');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsRegisteredClassesThatAreNotDrivers(): iterable
    {
        yield 'empty' => [''];

        yield 'missing class' => ['IgniterShop\Shipping\Drivers\Missing'];

        yield 'unrelated class' => [stdClass::class];

        yield 'interface itself' => [ShippingDriverInterface::class];

        yield 'driver of another domain' => [BankTransfer::class];

        yield 'required constructor arguments' => [ShippingDriverWithArguments::class];

        yield 'function name' => ['phpinfo'];
    }

    public function testNeverConstructsANonDriver(): void
    {
        SideEffectClass::$constructed = 0;
        $config                       = new ShippingConfig();
        $config->drivers              = ['side_effect' => SideEffectClass::class];

        try {
            (new ShippingDriverFactory($config))->make('side_effect');
            $this->fail('Expected InvalidDriverException.');
        } catch (InvalidDriverException) {
            $this->assertSame(0, SideEffectClass::$constructed);
        }
    }

    public function testLabelsListsUsableDriversOnly(): void
    {
        $config          = new ShippingConfig();
        $config->drivers = [FlatRate::CODE => FlatRate::class, 'broken' => stdClass::class, Pickup::CODE => Pickup::class];

        $this->assertSame([
            FlatRate::CODE => lang('Shipping.drivers.flatRate'),
            Pickup::CODE   => lang('Shipping.drivers.pickup'),
        ], (new ShippingDriverFactory($config))->labels());
    }
}
