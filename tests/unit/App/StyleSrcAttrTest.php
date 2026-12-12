<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\HTTP\ContentSecurityPolicy;
use CodeIgniter\Test\CIUnitTestCase;
use Config\ContentSecurityPolicy as CSPConfig;
use IgniterShop\Core\Config\Registrar;

/**
 * Only development lets inline style attributes through (the debug toolbar).
 *
 * @internal
 */
final class StyleSrcAttrTest extends CIUnitTestCase
{
    public function testDevelopmentAllowsInlineStyleAttributes(): void
    {
        $this->assertSame(['unsafe-inline'], Registrar::styleSrcAttr('development'));
    }

    public function testProductionTestingAndAnythingElseSendNothing(): void
    {
        foreach (['production', 'testing', 'staging', ''] as $environment) {
            $this->assertSame([], Registrar::styleSrcAttr($environment), $environment);
        }
    }

    public function testThePolicyOfTheRunningEnvironmentHasNoAttrDirective(): void
    {
        $this->assertSame('testing', ENVIRONMENT);
        $this->assertSame([], Registrar::ContentSecurityPolicy()['styleSrcAttr']);
    }

    public function testTheDevelopmentValueBecomesTheDirective(): void
    {
        $config = new CSPConfig();

        foreach (['development' => true, 'production' => false] as $environment => $expected) {
            $config->styleSrcAttr = Registrar::styleSrcAttr($environment);
            $csp                  = new ContentSecurityPolicy($config);
            $response             = service('response');
            $response->removeHeader('Content-Security-Policy');
            $csp->finalize($response);
            $header = $response->getHeaderLine('Content-Security-Policy');

            $this->assertSame($expected, str_contains($header, "style-src-attr 'unsafe-inline'"), $environment);
        }
    }
}
