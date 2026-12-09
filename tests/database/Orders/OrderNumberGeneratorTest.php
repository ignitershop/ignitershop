<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\I18n\Time;
use Config\Database;
use IgniterShop\Orders\Services\OrderNumberGenerator;
use IgniterShop\Testing\DatabaseTestCase;
use LogicException;
use OverflowException;

/**
 * @internal
 */
final class OrderNumberGeneratorTest extends DatabaseTestCase
{
    protected array $testsWithoutTransaction = [
        'testRefusesToRunOutsideATransaction',
        'testASecondTransactionWaitsForTheLockedSequence',
    ];

    public function testCountsPerYear(): void
    {
        $generator = new OrderNumberGenerator();

        $this->assertSame('2026000001', $generator->next(Time::parse('2026-01-01 00:00:00')));
        $this->assertSame('2026000002', $generator->next(Time::parse('2026-12-31 23:59:59')));
        $this->assertSame('2027000001', $generator->next(Time::parse('2027-01-01 00:00:00')));
        $this->assertSame('2026000003', $generator->next(Time::parse('2026-06-01 12:00:00')));

        $this->seeInDatabase('sequences', ['name' => 'orders', 'year' => 2026, 'last_value' => 3]);
        $this->seeInDatabase('sequences', ['name' => 'orders', 'year' => 2027, 'last_value' => 1]);
    }

    public function testRefusesWhenTheYearRunsOut(): void
    {
        $generator = new OrderNumberGenerator();
        $generator->next(Time::parse('2026-05-05'));
        db_connect()->table('sequences')->where('year', 2026)->update(['last_value' => OrderNumberGenerator::MAX_PER_YEAR - 1]);

        $this->assertSame('2026999999', $generator->next(Time::parse('2026-05-05')));

        $this->expectException(OverflowException::class);
        $generator->next(Time::parse('2026-05-05'));
    }

    public function testRefusesToRunOutsideATransaction(): void
    {
        $this->expectException(LogicException::class);

        (new OrderNumberGenerator())->next();
    }

    /**
     * Two placements at once: while the first transaction holds the
     * sequence row, the second cannot read it, and once the first commits
     * the second gets the next number.
     */
    public function testASecondTransactionWaitsForTheLockedSequence(): void
    {
        $first  = db_connect();
        $second = Database::connect('tests', false);
        $second->query('SET SESSION innodb_lock_wait_timeout = 1');
        // As RunsInTransaction does: a failed query throws inside a transaction
        $first->transException(true);
        $second->transException(true);

        try {
            $first->transBegin();
            $this->assertSame('2026000001', (new OrderNumberGenerator($first))->next(Time::parse('2026-03-03')));

            $second->transBegin();
            $blocked = false;

            try {
                (new OrderNumberGenerator($second))->next(Time::parse('2026-03-03'));
            } catch (DatabaseException $e) {
                $blocked = str_contains(strtolower($e->getMessage()), 'lock wait timeout');
            }

            $second->transRollback();
            $first->transCommit();

            $this->assertTrue($blocked, 'The second transaction read a locked sequence.');

            $second->transBegin();
            $this->assertSame('2026000002', (new OrderNumberGenerator($second))->next(Time::parse('2026-03-03')));
            $second->transCommit();
        } finally {
            // An open transaction would block the schema rebuild for ever.
            while ($second->transRollback()) {
                // unwind
            }

            while ($first->transRollback()) {
                // unwind
            }

            $first->transException(false);
            $second->close();
        }
    }

    public function testFormat(): void
    {
        $this->assertSame('2026000042', OrderNumberGenerator::format(2026, 42));
    }
}
