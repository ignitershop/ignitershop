<?php

declare(strict_types=1);

namespace Tests\Feature\App;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * hx-boost swaps only the body, so the filter asks for a full page load
 * when a boosted request crosses layouts or returns something other than HTML.
 *
 * @internal
 */
final class BoostBoundaryTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        // The shared response keeps headers (HX-Redirect) from earlier requests
        Services::resetSingle('response');
    }

    public function testBoostedNavigationWithinTheShopIsSwapped(): void
    {
        $result = $this->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true', 'HX-Current-URL' => site_url('cart')])->get('/');

        $result->assertOK();
        $this->assertFalse($result->response()->hasHeader('HX-Redirect'));
    }

    public function testBoostedRequestIntoAnotherLayoutLoadsTheFullPage(): void
    {
        Services::resetSingle('response');
        $result = $this->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true', 'HX-Current-URL' => site_url('admin/orders')])->get('/');

        $this->assertSame(site_url('/'), rtrim($result->response()->getHeaderLine('HX-Redirect'), '/') . '/');
        $this->assertSame('', (string) $result->response()->getBody());
    }

    public function testBoostedRequestForANonHtmlResponseLoadsItNormally(): void
    {
        $result = $this->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true', 'HX-Current-URL' => site_url('/')])->get('robots.txt');

        $this->assertStringEndsWith('robots.txt', $result->response()->getHeaderLine('HX-Redirect'));
    }

    public function testPlainRequestsAreUntouched(): void
    {
        $result = $this->get('robots.txt');

        $this->assertFalse($result->response()->hasHeader('HX-Redirect'));
    }
}
