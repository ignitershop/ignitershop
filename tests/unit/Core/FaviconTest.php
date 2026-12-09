<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\Favicon;

/**
 * @internal
 */
final class FaviconTest extends CIUnitTestCase
{
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();

        $this->public = sys_get_temp_dir() . '/favicon-test-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->public);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->public . '*') ?: []);
        rmdir($this->public);

        parent::tearDown();
    }

    public function testWithoutAnOwnFaviconTheIgniterShopIconsAreUsed(): void
    {
        $links = (new Favicon($this->public))->links();

        $this->assertSame(
            [Favicon::PLATFORM_PATH . 'favicon.ico', Favicon::PLATFORM_PATH . 'favicon.svg', Favicon::PLATFORM_PATH . 'apple-touch-icon.png'],
            array_column($links, 'href'),
        );
        $this->assertStringContainsString('href="' . esc(base_url(Favicon::PLATFORM_PATH . 'favicon.svg')) . '" type="image/svg+xml">', (new Favicon($this->public))->tags());
    }

    public function testTheInstallationsOwnFaviconWins(): void
    {
        file_put_contents($this->public . 'favicon.svg', '<svg/>');

        $this->assertSame([['rel' => 'icon', 'href' => 'favicon.svg', 'type' => 'image/svg+xml']], (new Favicon($this->public))->links());

        file_put_contents($this->public . 'apple-touch-icon.png', 'png');

        $this->assertSame(['favicon.svg', 'apple-touch-icon.png'], array_column((new Favicon($this->public))->links(), 'href'));
    }
}
