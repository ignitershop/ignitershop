<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Commands\ResolvesPath;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class ResolvesPathTest extends CIUnitTestCase
{
    #[DataProvider('provideResolve')]
    public function testResolve(string $path, string $expected): void
    {
        $resolver = new class () {
            use ResolvesPath;

            public function resolve(string $path): string
            {
                return $this->resolvePath($path);
            }
        };

        $this->assertSame($expected, $resolver->resolve($path));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideResolve(): iterable
    {
        $root = rtrim(ROOTPATH, '/\\') . '/';

        yield 'empty' => ['', ''];

        yield 'absolute' => ['/var/shop/catalog.json', '/var/shop/catalog.json'];

        yield 'backslash root' => ['\\shop\\catalog.json', '\\shop\\catalog.json'];

        yield 'drive with backslash' => ['C:\\shop\\catalog.json', 'C:\\shop\\catalog.json'];

        yield 'drive with slash' => ['C:/shop/catalog.json', 'C:/shop/catalog.json'];

        yield 'UNC' => ['\\\\server\\share\\catalog.json', '\\\\server\\share\\catalog.json'];

        yield 'stream wrapper' => ['phar://shop.phar/catalog.json', 'phar://shop.phar/catalog.json'];

        yield 'file URL' => ['file:///var/shop/catalog.json', 'file:///var/shop/catalog.json'];

        yield 'plain relative' => ['catalog/shop.json', $root . 'catalog/shop.json'];

        yield 'dot slash' => ['./catalog/shop.json', $root . './catalog/shop.json'];

        yield 'parent' => ['../shop.json', $root . '../shop.json'];
    }
}
