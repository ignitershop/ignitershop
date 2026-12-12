<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\Migrations;
use IgniterShop\Testing\Payments\BankAccount;
use RuntimeException;

/**
 * Base for tests that touch the database.
 *
 * The whole schema — every namespace — is built once per PHPUnit run, not
 * before every test: that DDL was where nearly all of the suite's time
 * went. Each test then runs inside a transaction rolled back afterwards,
 * seeds included, so every test starts from the same empty schema. Nested
 * transactions in the code under test only count depth inside it, so
 * they commit and roll back nothing.
 *
 * The same test database may serve the platform on its own and an
 * installation with more packages: when the migrations in it cannot be
 * rolled back (this run does not have some of them), it is emptied and
 * built again.
 *
 * A test that needs a real commit or rollback, or runs DDL (TRUNCATE
 * commits implicitly), is listed in `$testsWithoutTransaction` (or the
 * class sets `$isolateInTransaction = false`) and gets the schema rebuilt
 * around it instead.
 */
abstract class DatabaseTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate = true;

    /**
     * Every namespace: one schema serves the whole run.
     */
    protected $namespace;

    /**
     * Whether each test runs in a transaction rolled back afterwards.
     */
    protected bool $isolateInTransaction = true;

    /**
     * Test methods that need real commits and rollbacks (foreign key
     * errors, a service rolling back its own transaction). They run
     * without the wrapping transaction and the schema is rebuilt after them.
     *
     * @var list<string>
     */
    protected array $testsWithoutTransaction = [];

    /**
     * Languages switched on besides the default one (Settings › Languages),
     * set before every test so none depends on another's setting. Null:
     * every language the installation supports (`App::$supportedLocales`),
     * whichever is the default. A test of a fresh shop sets it to [].
     *
     * @var list<string>|null
     */
    protected ?array $shopLanguages = null;

    /**
     * Whether the schema in the test database is built and clean.
     */
    private static bool $schemaReady = false;

    protected function setUp(): void
    {
        // The shared auth service remembers who an earlier test signed in
        // as; that user is gone once the test is rolled back.
        Services::resetSingle('auth');

        // The shared throttler keeps the cache of the test that created it,
        // so rate limits (10 sign-in page views a minute) would count
        // across the whole run and answer later tests with a 429.
        Services::resetSingle('throttler');

        // A page under /en/ leaves the shared request and language service
        // in English; the next test starts in the shop's default language.
        Services::resetSingle('request');
        Services::resetSingle('language');

        // PHPUnit 11 has no public API for the running method's name
        // @phpstan-ignore method.internal
        if (in_array($this->name(), $this->testsWithoutTransaction, true)) {
            $this->isolateInTransaction = false;
        }

        parent::setUp();
        if ($this->isolateInTransaction) {
            // Inside a transaction CI4 returns false on a failed query
            // instead of throwing; keep it throwing, as it does outside one.
            $this->db->transException(true)->transBegin();
        }
        // Seeds after the transaction opens, so they roll back with the test.
        $this->runSeeds();

        setting('Languages.enabled', $this->shopLanguages ?? array_values(array_diff(
            array_unique(config('App')->supportedLocales),
            [config('App')->defaultLocale],
        )));
    }

    protected function tearDown(): void
    {
        if ($this->isolateInTransaction) {
            // A failed query unwinds every transaction, and whatever ran
            // after it was committed: rebuild the schema for the next test.
            if ($this->transactionDepth() === 0) {
                self::$schemaReady = false;
            }

            // Unwind whatever the test left open, down to the outermost one.
            while ($this->db->transRollback()) {
                // keep going
            }

            $this->db->transException(false);
        } else {
            self::$schemaReady = false;
        }

        // codeigniter4/settings caches what it read or wrote; the rows are
        // gone after the rollback, so the cache must go too
        Services::resetSingle('settings');
        BankAccount::restore();

        // A page under /en/ leaves the shared request and language service in
        // English. setUp() resets them for the next database test, but a plain
        // unit test (CIUnitTestCase) does not, and in random order it would
        // run in English after this one.
        Services::resetSingle('request');
        Services::resetSingle('language');

        parent::tearDown();
    }

    protected function setUpMigrate(): void
    {
        if (self::$schemaReady) {
            return;
        }

        $this->namespace = null;

        try {
            $this->regressDatabase();
        } catch (RuntimeException $e) {
            // Only a gap: the history names migrations this run does not
            // have, because the database was last built with another set
            // of packages (the platform alone, or an installation with a
            // country pack). A migration whose down() fails still fails.
            if (! str_starts_with($e->getMessage(), lang('Migrations.gap'))) {
                throw $e;
            }

            $this->dropEveryTable();
        }

        $this->migrateDatabase();

        self::$schemaReady = true;
    }

    /**
     * Seeds run from setUp(), inside the test's transaction.
     */
    protected function setUpSeed(): void
    {
    }

    /**
     * A value read from a JSON column with the keys of every object
     * sorted, to compare with assertSame(): MySQL's JSON type stores
     * objects with its own key order (and its own spacing), MariaDB keeps
     * the text as written. Lists keep their order.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    protected static function sortedKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortedKeys($item);
            }
        }

        return $value;
    }

    /**
     * Empties the test database when its migrations cannot be rolled
     * back. The history table stays, emptied, because the migration runner
     * only creates it once per process.
     */
    private function dropEveryTable(): void
    {
        $history = config(Migrations::class)->table;
        $prefix  = $this->db->getPrefix();
        $forge   = Database::forge($this->DBGroup);

        $this->db->disableForeignKeyChecks();

        foreach ($this->db->listTables() as $table) {
            $name = $prefix !== '' && str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table;

            if ($name !== $history) {
                $forge->dropTable($name, true);
            }
        }

        $this->db->enableForeignKeyChecks();
        $this->db->table($history)->emptyTable();
        $this->db->resetDataCache();
    }

    private function transactionDepth(): int
    {
        return (fn (): int => $this->transDepth)->call($this->db);
    }
}
