<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\ClientAddress;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Throttles count an IPv4 address as one client and an IPv6 client by its
 * /64, so rotating addresses inside one /64 does not reset a limit.
 *
 * @internal
 */
final class ClientAddressTest extends CIUnitTestCase
{
    #[DataProvider('provideBucket')]
    public function testBucket(string $address, string $expected): void
    {
        $this->assertSame($expected, ClientAddress::bucket($address));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideBucket(): iterable
    {
        yield 'IPv4 as it is' => ['203.0.113.7', '203.0.113.7'];

        yield 'IPv6 by its /64' => ['2001:db8:1:2:aaaa:bbbb:cccc:dddd', '2001:db8:1:2::/64'];

        yield 'compressed IPv6' => ['2001:db8::1', '2001:db8::/64'];

        yield 'upper-case IPv6' => ['2001:DB8:1:2::FF', '2001:db8:1:2::/64'];

        yield 'IPv4-mapped IPv6' => ['::ffff:203.0.113.7', '203.0.113.7'];

        yield 'not an address' => ['0.0.0.0.0', '0.0.0.0.0'];
    }

    public function testAddressesInOneSlash64ShareAKey(): void
    {
        $this->assertSame(
            ClientAddress::key('2001:db8:1:2::1'),
            ClientAddress::key('2001:db8:1:2:ffff:ffff:ffff:fffe'),
        );
        $this->assertNotSame(ClientAddress::key('2001:db8:1:2::1'), ClientAddress::key('2001:db8:1:3::1'));
        $this->assertNotSame(ClientAddress::key('203.0.113.7'), ClientAddress::key('203.0.113.8'));
    }

    #[DataProvider('provideIsLoopback')]
    public function testIsLoopback(string $address, bool $expected): void
    {
        $this->assertSame($expected, ClientAddress::isLoopback($address));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideIsLoopback(): iterable
    {
        yield 'IPv4 loopback' => ['127.0.0.1', true];

        yield 'another IPv4 loopback' => ['127.1.2.3', true];

        yield 'IPv6 loopback' => ['::1', true];

        yield 'IPv4-mapped loopback' => ['::ffff:127.0.0.1', true];

        yield 'private IPv4' => ['192.168.1.10', false];

        yield 'public IPv6' => ['2001:db8::1', false];

        yield 'unspecified' => ['0.0.0.0', false];

        yield 'not an address' => ['localhost', false];
    }
}
