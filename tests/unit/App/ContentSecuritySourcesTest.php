<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use Config\ContentSecurityPolicy;
use IgniterShop\Consent\Libraries\ToolsContentSecurityPolicy;
use IgniterShop\Core\Config\ContentSecurity;
use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Payments\Config\Payments as PaymentsConfig;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Libraries\GatewayContentSecurity;
use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Drivers\ManualCarrier;
use IgniterShop\Shipping\Libraries\PickupPointAssets;
use Tests\Support\Core\FakeLayoutExtension;
use Tests\Support\Drivers\PaymentDriverWithArguments;
use Tests\Support\Payments\GatewayWithOrigins;
use Tests\Support\Shipping\FakeCarrier;

/**
 * Domains add origins to the Content-Security-Policy through
 * ContentSecurity::$sourceProviders; Core names none of them.
 *
 * @internal
 */
final class ContentSecuritySourcesTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        Factories::reset('config');

        parent::tearDown();
    }

    public function testShippingPaymentsAndConsentRegisterTheirSourcesInThisOrder(): void
    {
        $this->assertSame(
            [PickupPointAssets::class, GatewayContentSecurity::class, ToolsContentSecurityPolicy::class],
            OrderedList::classes(config(ContentSecurity::class)->sourceProviders),
        );
    }

    public function testProvidersAddTheirOriginsByOrderAndEachOnce(): void
    {
        $shipping           = new ShippingConfig();
        $shipping->carriers = ['manual' => ManualCarrier::class, FakeCarrier::CODE => FakeCarrier::class];
        Factories::injectMock('config', ShippingConfig::class, $shipping);

        $config                  = new ContentSecurity();
        $config->sourceProviders = [
            ...$config->sourceProviders,
            ['class' => FakeLayoutExtension::class, 'order' => 5],
            'Tests\Support\Core\NoSuchProvider',
            // Not a provider
            OrderedList::class,
        ];
        Factories::injectMock('config', ContentSecurity::class, $config);

        $policy = new ContentSecurityPolicy();

        $this->assertSame(['self', 'https://widget.fake-extension.test', 'https://maps.fake-carrier.test'], $policy->scriptSrc);
        $this->assertSame(['self', 'https://maps.fake-carrier.test'], $policy->frameSrc);
        $this->assertSame(['self'], $policy->connectSrc);
    }

    public function testPaymentDriversThatOptInAddTheirGatewayPages(): void
    {
        $payments          = new PaymentsConfig();
        $payments->drivers = [
            'bank_transfer' => BankTransfer::class,
            'gateway'       => GatewayWithOrigins::class,
            // Never built: it does not opt in, and it cannot be built anyway
            'arguments' => PaymentDriverWithArguments::class,
            'missing'   => 'Nope\Missing',
        ];
        Factories::injectMock('config', PaymentsConfig::class, $payments);

        $this->assertSame(['formAction' => ['https://pay.fake-gateway.test']], (new GatewayContentSecurity())->contentSecurityPolicy());
        $this->assertSame(['self', 'https://pay.fake-gateway.test'], (new ContentSecurityPolicy())->formAction);
    }

    public function testWithoutProvidersOnlyTheShopsOwnOrigin(): void
    {
        $config                  = new ContentSecurity();
        $config->sourceProviders = [];
        Factories::injectMock('config', ContentSecurity::class, $config);

        $policy = new ContentSecurityPolicy();

        $this->assertSame(['self'], $policy->scriptSrc);
        $this->assertSame(['self'], $policy->frameSrc);
        $this->assertSame(['self', 'data:', 'blob:'], $policy->imageSrc);
        $this->assertSame(['self'], $policy->formAction);
    }
}
