<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Payments\Config\Payments as PaymentsConfig;
use IgniterShop\Payments\Contracts\PaymentDriverInterface;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Drivers\CashOnDelivery;
use IgniterShop\Payments\Exceptions\InvalidDriverException;
use IgniterShop\Payments\Libraries\PaymentDriverFactory;
use IgniterShop\Shipping\Drivers\FlatRate;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\Support\Drivers\PaymentDriverWithArguments;
use Tests\Support\Drivers\SideEffectClass;

/**
 * @internal
 */
final class PaymentDriverFactoryTest extends CIUnitTestCase
{
    public function testBuildsRegisteredDriversByCode(): void
    {
        $factory = new PaymentDriverFactory();

        $this->assertInstanceOf(BankTransfer::class, $factory->make(BankTransfer::CODE));
        $this->assertInstanceOf(CashOnDelivery::class, $factory->make('cash_on_delivery'));
        $this->assertSame($factory->make(BankTransfer::CODE), $factory->make(BankTransfer::CODE));
    }

    public function testRejectsAClassName(): void
    {
        $this->expectException(InvalidDriverException::class);

        (new PaymentDriverFactory())->make(BankTransfer::class);
    }

    public function testRejectsAnUnknownCode(): void
    {
        $this->expectException(InvalidDriverException::class);

        (new PaymentDriverFactory())->make('missing');
    }

    #[DataProvider('provideRejectsRegisteredClassesThatAreNotDrivers')]
    public function testRejectsRegisteredClassesThatAreNotDrivers(string $class): void
    {
        $config          = new PaymentsConfig();
        $config->drivers = ['broken' => $class];

        $this->expectException(InvalidDriverException::class);

        (new PaymentDriverFactory($config))->make('broken');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsRegisteredClassesThatAreNotDrivers(): iterable
    {
        yield 'empty' => [''];

        yield 'missing class' => ['IgniterShop\Payments\Drivers\Missing'];

        yield 'unrelated class' => [stdClass::class];

        yield 'interface itself' => [PaymentDriverInterface::class];

        yield 'driver of another domain' => [FlatRate::class];

        yield 'required constructor arguments' => [PaymentDriverWithArguments::class];

        yield 'function name' => ['phpinfo'];
    }

    public function testNeverConstructsANonDriver(): void
    {
        SideEffectClass::$constructed = 0;
        $config                       = new PaymentsConfig();
        $config->drivers              = ['side_effect' => SideEffectClass::class];

        try {
            (new PaymentDriverFactory($config))->make('side_effect');
            $this->fail('Expected InvalidDriverException.');
        } catch (InvalidDriverException) {
            $this->assertSame(0, SideEffectClass::$constructed);
        }
    }

    public function testLabelsListsUsableDriversOnly(): void
    {
        $config          = new PaymentsConfig();
        $config->drivers = [BankTransfer::CODE => BankTransfer::class, 'broken' => stdClass::class];

        $this->assertSame([BankTransfer::CODE => lang('Payments.drivers.bankTransfer')], (new PaymentDriverFactory($config))->labels());
    }
}
