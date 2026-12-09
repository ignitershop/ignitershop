<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Migrations of every namespace run in the order of their file names. A
 * migration dated in the future sorts after the ones written later, so on a
 * fresh install a newer migration could run before the table it changes
 * exists. Every migration is therefore dated today or earlier.
 *
 * @internal
 */
final class MigrationDatesTest extends CIUnitTestCase
{
    public function testNoMigrationIsDatedInTheFuture(): void
    {
        $today = date('Y-m-d');

        foreach ($this->migrations() as $file) {
            $this->assertLessThanOrEqual($today, substr(basename($file), 0, 10), $file . ' is dated in the future.');
        }
    }

    /**
     * @return list<string>
     */
    private function migrations(): array
    {
        $package = dirname(__DIR__, 3);
        $files   = glob($package . '/src/*/Database/Migrations/*.php') ?: [];

        $this->assertNotSame([], $files);

        return $files;
    }
}
