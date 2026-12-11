<?php

declare(strict_types=1);

namespace Tests\Unit\Testing;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Testing\LocalEnv;

/**
 * @internal
 */
final class LocalEnvTest extends CIUnitTestCase
{
    private const string DOTTED     = 'igniterlocalenv.probe.value';
    private const string UNDERSCORE = 'igniterlocalenv_probe_value';

    protected function tearDown(): void
    {
        putenv(self::DOTTED);
        putenv(self::UNDERSCORE);
        parent::tearDown();
    }

    public function testGetReadsTheUnderscoreFormComposerPassesOn(): void
    {
        $this->assertNull(LocalEnv::get(self::DOTTED));

        putenv(self::UNDERSCORE . '=MySQLi');

        $this->assertSame('MySQLi', LocalEnv::get(self::DOTTED));
    }

    public function testTheDottedFormWinsOverTheUnderscoreForm(): void
    {
        putenv(self::UNDERSCORE . '=underscore');
        putenv(self::DOTTED . '=dotted');

        $this->assertSame('dotted', LocalEnv::get(self::DOTTED));
    }
}
