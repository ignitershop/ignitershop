<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Config\Texts;
use IgniterShop\Core\Libraries\Language;

/**
 * Language files of the namespaces in Texts::$overrides win over the
 * others, whatever order the namespaces were registered in.
 *
 * @internal
 */
final class TextOverridesTest extends CIUnitTestCase
{
    private const string FIRST  = 'Tests\Support\Texts\First';
    private const string SECOND = 'Tests\Support\Texts\Second';

    protected function setUp(): void
    {
        parent::setUp();

        $support = rtrim(SUPPORTPATH, '\\/');

        service('autoloader')
            ->addNamespace(self::FIRST, $support . '/Texts/First')
            ->addNamespace(self::SECOND, $support . '/Texts/Second');
    }

    protected function tearDown(): void
    {
        service('autoloader')->removeNamespace(self::FIRST)->removeNamespace(self::SECOND);

        parent::tearDown();
    }

    public function testTheShopsLanguageServiceIsThePlatforms(): void
    {
        $this->assertInstanceOf(Language::class, service('language'));
        $this->assertSame('en', service('language', 'en', false)->getLocale());
    }

    public function testWithoutOverridesTheNamespaceRegisteredLaterWins(): void
    {
        $this->overrides([]);

        $this->assertSame('second', lang('TextOrder.line', [], 'en'));
        $this->assertSame('first', lang('TextOrder.group.kept', [], 'en'));
        $this->assertSame('second', lang('TextOrder.group.replaced', [], 'en'));
    }

    public function testAnOverridingNamespaceWinsWhereverItWasRegistered(): void
    {
        $this->overrides([self::FIRST]);

        // Its keys win …
        $this->assertSame('first', lang('TextOrder.line', [], 'en'));
        $this->assertSame('first', lang('TextOrder.group.replaced', [], 'en'));
        $this->assertSame('first', lang('TextOrder.group.kept', [], 'en'));

        // … and the keys it does not define stay the others'.
        $this->assertSame('second', lang('TextOrder.other', [], 'en'));
        $this->assertSame('second', lang('TextOrder.group.own', [], 'en'));
    }

    public function testOverridesAreAppliedInTheConfiguredOrder(): void
    {
        $this->overrides([self::SECOND, self::FIRST]);
        $this->assertSame('first', lang('TextOrder.line', [], 'en'));

        $this->overrides([self::FIRST, self::SECOND]);
        $this->assertSame('second', lang('TextOrder.line', [], 'en'));
    }

    public function testANamespaceWithoutTheFileChangesNothing(): void
    {
        $this->overrides(['Tests\Support\Texts\Missing', self::FIRST]);

        $this->assertSame('first', lang('TextOrder.line', [], 'en'));
        // A key nobody defines comes back as it is.
        $this->assertSame('TextOrder.nothing', lang('TextOrder.nothing', [], 'en'));
    }

    /**
     * @param list<string> $namespaces
     */
    private function overrides(array $namespaces): void
    {
        $config            = new Texts();
        $config->overrides = $namespaces;
        Factories::injectMock('config', Texts::class, $config);

        // Loaded files are cached in the service.
        Services::resetSingle('language');
    }
}
