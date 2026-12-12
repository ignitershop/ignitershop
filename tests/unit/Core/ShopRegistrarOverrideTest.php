<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Config\Factories;
use CodeIgniter\Session\Handlers\DatabaseHandler;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Exceptions;
use Config\Session as SessionConfig;
use IgniterShop\Core\Config\Registrar;

/**
 * A shop's Registrar wins over the platform's value for the keys the
 * platform marks as changeable, and for nothing else.
 *
 * @internal
 */
final class ShopRegistrarOverrideTest extends CIUnitTestCase
{
    public function testTheShopsValueIsLeftAloneForAChangeableKey(): void
    {
        $platform = ['errorViewPath' => '/platform/errors'];

        $this->assertSame([], Registrar::withoutShopKeys('Exceptions', $platform, [ShopWithErrorPath::class]));
    }

    public function testTheShopDoesNotNeedToSetEveryKey(): void
    {
        $platform = ['driver' => 'Platform\\Handler', 'savePath' => 'ci_sessions'];

        $this->assertSame(
            ['driver' => 'Platform\\Handler'],
            Registrar::withoutShopKeys('Session', $platform, [ShopWithSessionKeys::class]),
        );
    }

    public function testAKeyThePlatformDoesNotListKeepsThePlatformsValue(): void
    {
        $platform = ['container' => '<div hidden>{template}</div>'];

        $this->assertSame($platform, Registrar::withoutShopKeys('Honeypot', $platform, [ShopWithHoneypot::class]));
    }

    public function testASecurityKeyIsNotChangeable(): void
    {
        foreach (['Security', 'Cookie', 'ContentSecurityPolicy', 'Filters', 'App'] as $config) {
            $this->assertArrayNotHasKey($config, Registrar::SHOP_MAY_CHANGE, $config);
        }
    }

    public function testAnUnlistedKeyOfAListedClassKeepsThePlatformsValue(): void
    {
        $platform = ['errorViewPath' => '/platform/errors', 'other' => 'platform'];

        $this->assertSame(
            ['other' => 'platform'],
            Registrar::withoutShopKeys('Exceptions', $platform, [ShopWithErrorPath::class]),
        );
    }

    public function testTheMailKeysAreSpelledOut(): void
    {
        $platform = ['mailType' => 'html', 'fromEmail' => 'a@example.test', 'newsletter' => 'platform'];

        $this->assertSame(['newsletter' => 'platform'], Registrar::withoutShopKeys('Email', $platform, [ShopWithMail::class]));
    }

    public function testNothingIsAutoloaded(): void
    {
        $asked = [];
        $spy   = static function (string $class) use (&$asked): void {
            $asked[] = $class;
        };

        spl_autoload_register($spy, true, true);

        try {
            $platform = ['errorViewPath' => '/platform/errors'];
            $result   = Registrar::withoutShopKeys('Exceptions', $platform, ['App\\Config\\Registrar', 'Config\\NoSuchRegistrar']);
        } finally {
            spl_autoload_unregister($spy);
        }

        $this->assertSame([], $asked);
        $this->assertSame($platform, $result);
    }

    public function testAFreshConfigTakesTheShopsValueThroughCodeIgniter(): void
    {
        $registrars = BaseConfig::$registrars;
        $suffix     = bin2hex(random_bytes(4));
        $class      = 'Tests\\TmpShop\\Registrar' . $suffix;
        $file       = APPPATH . 'Config/TmpShopRegistrar' . $suffix . '.php';

        file_put_contents($file, <<<PHP
            <?php

            namespace Tests\\TmpShop;

            final class Registrar{$suffix}
            {
                public static function Exceptions(): array
                {
                    return ['errorViewPath' => '/shop/errors'];
                }

                public static function Session(): array
                {
                    return ['savePath' => 'shop_sessions', 'driver' => 'Shop\\\\Handler'];
                }
            }
            PHP);

        try {
            require_once $file;

            // The shop first, the platform after it: the order CodeIgniter gives them
            BaseConfig::$registrars = [new $class(), new Registrar()];
            Factories::reset('config');

            $exceptions = new Exceptions();

            $this->assertSame('/shop/errors', $exceptions->errorViewPath);

            $session = new SessionConfig();

            $this->assertSame('shop_sessions', $session->savePath);
            // not marked as the shop's: the platform's value stays
            $this->assertSame(DatabaseHandler::class, $session->driver);
        } finally {
            BaseConfig::$registrars = $registrars;
            Factories::reset('config');
            unlink($file);
        }
    }

    public function testMissingRegistrarsOrMethodsChangeNothing(): void
    {
        $platform = ['errorViewPath' => '/platform/errors'];

        $this->assertSame($platform, Registrar::withoutShopKeys('Exceptions', $platform, ['Nope\\Registrar', ShopWithHoneypot::class]));
        $this->assertSame($platform, Registrar::withoutShopKeys('Exceptions', $platform, []));
    }

    public function testWithoutAShopRegistrarThePlatformValuesStand(): void
    {
        $this->assertSame(dirname(__DIR__, 3) . '/src/Core/Views/errors', Registrar::Exceptions()['errorViewPath']);
        $this->assertSame('ci_sessions', Registrar::Session()['savePath']);
    }
}

/**
 * @internal
 */
final class ShopWithErrorPath
{
    /**
     * @return array<string, string>
     */
    public static function Exceptions(): array
    {
        return ['errorViewPath' => '/shop/errors', 'other' => 'shop'];
    }
}

/**
 * @internal
 */
final class ShopWithSessionKeys
{
    /**
     * @return array<string, string>
     */
    public static function Session(): array
    {
        return ['savePath' => 'shop_sessions', 'driver' => 'Shop\\Handler'];
    }
}

/**
 * @internal
 */
final class ShopWithHoneypot
{
    /**
     * @return array<string, string>
     */
    public static function Honeypot(): array
    {
        return ['container' => '<div>{template}</div>'];
    }
}

/**
 * @internal
 */
final class ShopWithMail
{
    /**
     * @return array<string, string>
     */
    public static function Email(): array
    {
        return ['mailType' => 'text', 'fromEmail' => 'shop@example.com'];
    }
}
