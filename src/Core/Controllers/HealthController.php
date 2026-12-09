<?php

declare(strict_types=1);

namespace IgniterShop\Core\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\Database\ConnectionInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use IgniterShop\Core\Libraries\ClientAddress;
use Throwable;

/**
 * Container health check.
 *
 * Extends the framework controller, not BaseController, so it loads no
 * helpers, session or layout. It always answers 200 while PHP serves
 * requests: a database outage is reported in the body but does not mark
 * the container unhealthy, or the orchestrator would restart the only
 * replica over a problem a restart cannot fix.
 *
 * Only a caller on this machine (the container's own probe on a loopback
 * address) gets the database state. Anyone else, should the route be
 * reachable from outside, gets a bare `ok` without a database query, so
 * the probe cannot be used to load the database.
 */
class HealthController extends Controller
{
    public function index(): ResponseInterface
    {
        $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'no-store');

        if (! $this->request instanceof IncomingRequest || ! ClientAddress::isLoopback($this->request->getIPAddress())) {
            return $this->response->setJSON(['status' => 'ok']);
        }

        $database = self::databaseReachable(Database::connect());

        return $this->response
            ->setJSON([
                'status'   => $database ? 'ok' : 'degraded',
                'database' => $database,
                'time'     => date('c'),
            ]);
    }

    /**
     * One trivial query; any failure (connect, auth, timeout) is false.
     *
     * @param ConnectionInterface<object|resource, object|resource> $db
     */
    public static function databaseReachable(ConnectionInterface $db): bool
    {
        try {
            return $db->simpleQuery('SELECT 1') !== false;
        } catch (Throwable) {
            return false;
        }
    }
}
