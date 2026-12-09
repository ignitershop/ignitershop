<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\LanguageNames;

/**
 * @internal
 */
final class LanguageNamesTest extends CIUnitTestCase
{
    public function testNamesALanguageInTheGivenLanguage(): void
    {
        $this->assertSame('Slovak', LanguageNames::name('sk', 'en'));
        $this->assertSame('English', LanguageNames::name('en', 'en'));
    }

    public function testCapitalisesTheFirstLetter(): void
    {
        $this->assertSame('Slovenčina', LanguageNames::name('sk', 'sk'));
        $this->assertSame('Čeština', LanguageNames::name('cs', 'cs'));
    }

    public function testNamesAnyLocaleWithoutALanguageFile(): void
    {
        $this->assertSame('Croatian', LanguageNames::name('hr', 'en'));
    }

    public function testDefaultsToTheCurrentLanguage(): void
    {
        service('language')->setLocale('en');

        $this->assertSame('German', LanguageNames::name('de'));
    }

    public function testFallsBackToTheCode(): void
    {
        $this->assertSame('QQ', LanguageNames::name('qq', 'en'));
        $this->assertSame('', LanguageNames::name('', 'en'));
    }
}
