<?php

declare(strict_types=1);

namespace Tests\Database\App;

use CodeIgniter\Test\StreamFilterTrait;
use IgniterShop\Pages\Database\Seeds\LegalPagesSeeder;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * `app:init` sets up a shop on an empty database (publish, migrate --all,
 * the install seeders) and changes nothing when it runs again.
 *
 * The test runs DDL, so it runs outside the wrapping transaction and the
 * schema is rebuilt after it.
 *
 * @internal
 */
final class InitAppTest extends DatabaseTestCase
{
    use StreamFilterTrait;

    /**
     * Tables the install seeders fill.
     */
    private const array SEEDED = ['tax_classes', 'payment_methods', 'shipping_methods', 'pages'];

    protected bool $isolateInTransaction = false;

    public function testInitialisesAnEmptyDatabaseAndIsSafeToRunAgain(): void
    {
        $this->regressDatabase();
        $this->db->resetDataCache();
        $this->assertFalse($this->db->tableExists('products'));

        command('app:init');

        $this->assertStringContainsString(lang('App.init.done'), $this->getStreamFilterBuffer());
        $this->db->resetDataCache();
        $this->assertTrue($this->db->tableExists('products'));

        foreach (LegalPagesSeeder::CODES as $code) {
            $this->seeInDatabase('pages', ['code' => $code]);
        }

        $counts = $this->seededCounts();

        foreach ($counts as $table => $count) {
            $this->assertGreaterThan(0, $count, $table . ' is empty after app:init.');
        }

        $this->resetStreamFilterBuffer();
        command('app:init');

        $this->assertStringContainsString(lang('App.init.done'), $this->getStreamFilterBuffer());
        $this->assertSame($counts, $this->seededCounts());
    }

    /**
     * @return array<string, int>
     */
    private function seededCounts(): array
    {
        $counts = [];

        foreach (self::SEEDED as $table) {
            $counts[$table] = $this->db->table($table)->countAllResults();
        }

        return $counts;
    }
}
