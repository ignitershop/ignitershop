<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\PlatformVersion;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class PlatformVersionTest extends CIUnitTestCase
{
    #[DataProvider('provideLabel')]
    public function testLabel(?string $prettyVersion, ?string $reference, string $label, bool $release): void
    {
        $version = new PlatformVersion($prettyVersion, $reference);

        $this->assertSame($label, $version->label());
        $this->assertSame($label, (string) $version);
        $this->assertSame($release, $version->isRelease());
    }

    /**
     * @return iterable<string, array{string|null, string|null, string, bool}>
     */
    public static function provideLabel(): iterable
    {
        yield 'release' => ['0.1.0', 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2', '0.1.0', true];

        yield 'tag with a v' => ['v1.2.0-beta1', null, 'v1.2.0-beta1', true];

        yield 'branch' => ['dev-main', 'A1B2C3D4E5F6A1B2C3D4E5F6A1B2C3D4E5F6A1B2', 'dev@a1b2c3d', false];

        yield 'branch alias' => ['1.x-dev', 'a1b2c3d4e5f6', 'dev@a1b2c3d', false];

        yield 'path without a commit' => ['dev-develop', null, 'dev', false];

        yield 'not a commit' => ['dev-develop', 'not-a-hash', 'dev', false];

        yield 'unknown' => [null, null, 'dev', false];

        yield 'empty' => ['', '', 'dev', false];
    }

    public function testTheInstalledVersionComesFromComposer(): void
    {
        // A checkout is a path or branch install, a release shows its tag
        $this->assertMatchesRegularExpression(
            '/\A(?:dev(?:@[0-9a-f]{7})?|v?\d+\.\d+\.\d+\S*)\z/',
            PlatformVersion::installed()->label(),
        );
    }
}
