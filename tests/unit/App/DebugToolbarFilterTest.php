<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Filters;
use IgniterShop\Core\Filters\DebugToolbar;

/**
 * @internal
 */
final class DebugToolbarFilterTest extends CIUnitTestCase
{
    public function testTheToolbarFilterIsThePlatforms(): void
    {
        $this->assertSame(DebugToolbar::class, config(Filters::class)->aliases['toolbar']);
    }

    public function testARedirectGetsAnEmptyBody(): void
    {
        $response = single_service('redirectresponse')->redirect('/');
        $this->assertNull($response->getBody());

        (new DebugToolbar())->after(service('request'), $response);

        $this->assertSame('', $response->getBody());
    }

    public function testABodyIsKept(): void
    {
        $response = service('response')->setBody('<html><head></head></html>');

        (new DebugToolbar())->after(service('request'), $response);

        $this->assertSame('<html><head></head></html>', $response->getBody());
    }
}
