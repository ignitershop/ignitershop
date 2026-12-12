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

    public function testDevelopmentSendsAnUnnoncedAttrDirectiveAndAStrictStyleSrc(): void
    {
        $policy = $this->policyFor('development');

        $this->assertSame("'unsafe-inline'", $this->directive($policy, 'style-src-attr'));
        $this->assertStringNotContainsString('unsafe-inline', (string) $this->directive($policy, 'style-src'));
        $this->assertStringContainsString("'nonce-", (string) $this->directive($policy, 'style-src'));
    }

    public function testProductionSendsNoAttrDirective(): void
    {
        $policy = $this->policyFor('production');

        $this->assertNull($this->directive($policy, 'style-src-attr'));
        $this->assertStringNotContainsString('unsafe-inline', $policy);
    }

    private function policyFor(string $environment): string
    {
        $config               = new CSPConfig();
        $config->styleSrc     = 'self';
        $config->styleSrcAttr = Registrar::styleSrcAttr($environment);
        $csp                  = new ContentSecurityPolicy($config);

        // A fresh response: the shared one would carry this policy into later tests.
        $response = service('response', null, false);

        $csp->getStyleNonce();
        $csp->finalize($response);

        return $response->getHeaderLine('Content-Security-Policy');
    }

    private function directive(string $policy, string $name): ?string
    {
        foreach (explode('; ', $policy) as $part) {
            if (str_starts_with($part, $name . ' ')) {
                return substr($part, strlen($name) + 1);
            }
        }

        return null;
    }
}
