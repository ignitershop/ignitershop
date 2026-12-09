<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use DateTimeImmutable;

/**
 * @internal
 */
final class FormatHelperTest extends CIUnitTestCase
{
    private string $locale;

    protected function setUp(): void
    {
        parent::setUp();

        helper('format');
        $this->locale = service('language')->getLocale();
    }

    protected function tearDown(): void
    {
        service('language')->setLocale($this->locale);

        parent::tearDown();
    }

    public function testAnIsoDateReadsTheSlovakWay(): void
    {
        service('language')->setLocale('sk');

        $this->assertSame('19. 11. 2026', format_date('2026-11-19'));
        $this->assertSame('5. 1. 2027', format_date('2027-01-05'));
        // A datetime string keeps only its date
        $this->assertSame('19. 11. 2026', format_date('2026-11-19 23:30:00'));
    }

    public function testEachLanguageHasItsOwnPattern(): void
    {
        service('language')->setLocale('en');

        $this->assertSame('19/11/2026', format_date('2026-11-19'));
        $this->assertSame('05/01/2027', format_date('2027-01-05'));
    }

    public function testDateObjects(): void
    {
        service('language')->setLocale('sk');

        $this->assertSame('19. 11. 2026', format_date(Time::parse('2026-11-19 10:00:00')));
        $this->assertSame('19. 11. 2026', format_date(new DateTimeImmutable('2026-11-19')));
    }

    public function testNothingToShow(): void
    {
        $this->assertSame('', format_date(null));
        $this->assertSame('', format_date(''));
        $this->assertSame('', format_date('not a date'));
    }
}
