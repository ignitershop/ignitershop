<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Filters\PermissionsPolicy;

/**
 * @internal
 */
final class PermissionsPolicyTest extends CIUnitTestCase
{
    public function testTheHeaderTurnsOffUnusedFeatures(): void
    {
        $response = service('response');
        $response->removeHeader(PermissionsPolicy::HEADER);

        (new PermissionsPolicy())->after(service('request'), $response);

        $this->assertSame('camera=(), microphone=(), geolocation=(), payment=()', $response->getHeaderLine('Permissions-Policy'));
    }

    public function testAPolicySetByTheControllerIsKept(): void
    {
        $response = service('response');
        $response->setHeader(PermissionsPolicy::HEADER, 'camera=(self)');

        (new PermissionsPolicy())->after(service('request'), $response);

        $this->assertSame('camera=(self)', $response->getHeaderLine('Permissions-Policy'));

        $response->removeHeader(PermissionsPolicy::HEADER);
    }
}
