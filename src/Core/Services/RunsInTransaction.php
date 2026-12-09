<?php

declare(strict_types=1);

namespace IgniterShop\Core\Services;

use Closure;
use CodeIgniter\Database\BaseConnection;
use Throwable;

/**
 * All or nothing: commits when the callback returns, rolls back and
 * rethrows when it throws (a refused validation as much as a failed query).
 *
 * Inside a transaction CI4 swallows query errors by default and only marks
 * the transaction as failed, while transCommit() would still commit. So
 * query errors are turned into exceptions for the duration of the callback.
 * They are turned on for the outermost transaction and switched off only
 * when that one ends; a nested call (StockService inside an order's
 * transaction) leaves them alone.
 *
 * @internal
 */
trait RunsInTransaction
{
    /**
     * @template T
     *
     * @param Closure(): T                                     $callback
     * @param BaseConnection<object|resource, object|resource> $db
     *
     * @return T
     */
    private function transaction(BaseConnection $db, Closure $callback): mixed
    {
        $outermost = $db->transDepth === 0;

        if ($outermost) {
            $db->transException(true);
        }

        $db->transBegin();

        try {
            $result = $callback();
            $db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        } finally {
            if ($outermost) {
                $db->transException(false);
            }
        }
    }
}
