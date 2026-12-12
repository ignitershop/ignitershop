<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use IgniterShop\Core\Filters\NoIndex;
use IgniterShop\Testing\Locales;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class NoIndexFilterTest extends CIUnitTestCase
{
    #[DataProvider('provideOnlyPrivatePathsGetTheHeader')]
    public function testOnlyPrivatePathsGetTheHeader(string $path, bool $expected): void
    {
        $path   = str_replace('{locale}', Locales::second(), $path);
        $config = config(App::class);

        $request  = new IncomingRequest($config, new SiteURI($config, $path), null, new UserAgent());
        $response = service('response', $config, false);
        (new NoIndex())->after($request, $response);

        $this->assertSame($expected, $response->hasHeader(NoIndex::HEADER), $path);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideOnlyPrivatePathsGetTheHeader(): iterable
    {
        yield 'home' => ['', false];

        yield 'prefixed home' => ['{locale}', false];

        yield 'prefixed home with a slash' => ['{locale}/', false];

        yield 'cart' => ['cart', true];

        yield 'cart below the first segment' => ['cart/items', true];

        yield 'prefixed cart' => ['{locale}/cart', true];

        yield 'order page' => ['orders/01HZX3Y8ZD6K8E5W2V9N4Q7R1T', true];

        yield 'content page named like a private path' => ['page/orders', false];

        yield 'category named like a private path' => ['c/account', false];

        yield 'product named like a private path' => ['p/cart', false];

        yield 'prefixed content page' => ['{locale}/page/orders', false];

        yield 'a path that only starts like one' => ['cartoons', false];
    }
}
