<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AuthLanguageTest extends CIUnitTestCase
{
    private string $locale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->locale = service('language')->getLocale();
    }

    protected function tearDown(): void
    {
        service('language')->setLocale($this->locale);

        parent::tearDown();
    }

    /**
     * Shield's Slovak file says "Emailová adresa"; the platform spells it
     * with the hyphen, like the rest of its Slovak copy.
     */
    public function testSlovakSignInLabelIsSpelledWithAHyphen(): void
    {
        service('language')->setLocale('sk');

        $this->assertSame('E-mailová adresa', lang('Auth.email'));
    }
}
