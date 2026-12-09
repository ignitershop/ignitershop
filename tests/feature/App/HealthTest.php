<?php

declare(strict_types=1);

namespace Tests\Feature\App;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use IgniterShop\Core\Controllers\HealthController;
use IgniterShop\Testing\RemoteAddress;

/**
 * @internal
 */
final class HealthTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use RemoteAddress;

    protected function setUp(): void
    {
        parent::setUp();

        // The container's own probe
        $this->fromAddress('127.0.0.1');
    }

    protected function tearDown(): void
    {
        $this->resetRemoteAddress();

        parent::tearDown();
    }

    public function testHealthAnswersJsonWithTheDatabaseState(): void
    {
        $result = $this->get('health');

        $result->assertStatus(200);
        $this->assertStringStartsWith('application/json', $result->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));

        $body = json_decode((string) $result->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($body);
        $this->assertSame(['status', 'database', 'time'], array_keys($body));
        $this->assertSame('ok', $body['status']);
        $this->assertTrue($body['database']);
        $this->assertIsString($body['time']);
    }

    public function testARemoteCallerGetsNoDatabaseState(): void
    {
        $this->fromAddress('203.0.113.7');

        foreach (['health', 'health/'] as $path) {
            $result = $this->get($path);

            $result->assertStatus(200);
            $this->assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));
            $this->assertSame(['status' => 'ok'], json_decode((string) $result->response()->getBody(), true, 512, JSON_THROW_ON_ERROR));
        }
    }

    public function testHealthSetsNoCookie(): void
    {
        // The shared response keeps cookies an earlier test set (e.g. the cart)
        Services::resetSingle('response');

        $response = $this->get('health')->response();

        $this->assertFalse($response->hasHeader('Set-Cookie'));
        $this->assertSame([], $response->getCookies());
    }

    public function testUnreachableDatabaseIsReported(): void
    {
        $unreachable = Database::connect([
            'DBDriver' => 'MySQLi',
            'hostname' => '127.0.0.1',
            'port'     => 1,
            'username' => 'nobody',
            'password' => '',
            'database' => 'none',
            'DBDebug'  => true,
        ], false);

        $this->assertFalse(HealthController::databaseReachable($unreachable));
        $this->assertTrue(HealthController::databaseReachable(Database::connect()));
    }
}
