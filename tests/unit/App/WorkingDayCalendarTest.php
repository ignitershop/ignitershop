<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Config\Factories;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Config\Calendar as CalendarConfig;
use IgniterShop\Core\Contracts\WorkingDayCalendarInterface;
use IgniterShop\Core\Libraries\WeekendCalendar;
use InvalidArgumentException;
use stdClass;
use UnexpectedValueException;

/**
 * The platform's default calendar and the accessor. The config is pinned
 * here, so the tests also pass in an installation whose country pack sets
 * another calendar.
 *
 * @internal
 */
final class WorkingDayCalendarTest extends CIUnitTestCase
{
    public function testTheDefaultKnowsWeekendsOnly(): void
    {
        $calendar = $this->calendar();

        // Friday, Saturday, Sunday, Monday.
        $this->assertTrue($calendar->isWorkingDay(Time::parse('2026-11-20 10:00:00')));
        $this->assertFalse($calendar->isWorkingDay(Time::parse('2026-11-21 10:00:00')));
        $this->assertFalse($calendar->isWorkingDay(Time::parse('2026-11-22 10:00:00')));
        $this->assertTrue($calendar->isWorkingDay(Time::parse('2026-11-23 10:00:00')));

        // No public holidays: 25 December 2026 is a Friday like any other.
        $this->assertTrue($calendar->isWorkingDay(Time::parse('2026-12-25 10:00:00')));
        $this->assertFalse($calendar->isHoliday(Time::parse('2026-12-25 10:00:00')));
    }

    public function testNextWorkingDayKeepsAWorkingDayAndTheTimeOfDay(): void
    {
        $calendar = $this->calendar();

        $this->assertSame('2026-11-20 23:59:59', $calendar->nextWorkingDay(Time::parse('2026-11-20 23:59:59'))->toDateTimeString());
        $this->assertSame('2026-11-23 23:59:59', $calendar->nextWorkingDay(Time::parse('2026-11-21 23:59:59'))->toDateTimeString());
        $this->assertSame('2026-11-23 08:15:00', $calendar->nextWorkingDay(Time::parse('2026-11-22 08:15:00'))->toDateTimeString());
    }

    public function testAddingWorkingDaysSkipsTheWeekend(): void
    {
        $calendar = $this->calendar();
        $thursday = Time::parse('2026-11-19 09:00:00');

        $this->assertSame('2026-11-19 09:00:00', $calendar->addWorkingDays($thursday, 0)->toDateTimeString());
        $this->assertSame('2026-11-20 09:00:00', $calendar->addWorkingDays($thursday, 1)->toDateTimeString());
        $this->assertSame('2026-11-23 09:00:00', $calendar->addWorkingDays($thursday, 2)->toDateTimeString());
        $this->assertSame('2026-12-03 09:00:00', $calendar->addWorkingDays($thursday, 10)->toDateTimeString());

        // From a Saturday: zero is the Monday, one is the Monday too (the
        // first working day after the Saturday).
        $saturday = Time::parse('2026-11-21 09:00:00');
        $this->assertSame('2026-11-23', $calendar->addWorkingDays($saturday, 0)->format('Y-m-d'));
        $this->assertSame('2026-11-23', $calendar->addWorkingDays($saturday, 1)->format('Y-m-d'));
        $this->assertSame('2026-11-24', $calendar->addWorkingDays($saturday, 2)->format('Y-m-d'));

        // The argument is left as it was.
        $this->assertSame('2026-11-19 09:00:00', $thursday->toDateTimeString());
    }

    public function testNegativeWorkingDaysAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calendar()->addWorkingDays(Time::parse('2026-11-19 09:00:00'), -1);
    }

    public function testTheWeekendIsConfigurable(): void
    {
        $calendar = $this->calendar('5, 6');

        $this->assertFalse($calendar->isWorkingDay(Time::parse('2026-11-20 10:00:00')));
        $this->assertFalse($calendar->isWorkingDay(Time::parse('2026-11-21 10:00:00')));
        $this->assertTrue($calendar->isWorkingDay(Time::parse('2026-11-22 10:00:00')));
        $this->assertSame('2026-11-22', $calendar->nextWorkingDay(Time::parse('2026-11-20 10:00:00'))->format('Y-m-d'));

        // No weekend at all.
        $this->assertTrue($this->calendar('')->isWorkingDay(Time::parse('2026-11-22 10:00:00')));
    }

    public function testAnUnknownWeekendDayIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calendar('6,8');
    }

    public function testAWeekWithoutAWorkingDayIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calendar('1,2,3,4,5,6,7');
    }

    public function testTheServiceCreatesTheConfiguredCalendar(): void
    {
        $config         = new CalendarConfig();
        $config->driver = WeekendCalendar::class;
        Factories::injectMock('config', CalendarConfig::class, $config);

        $calendar = service('workingDayCalendar', false);

        $this->assertInstanceOf(WorkingDayCalendarInterface::class, $calendar);
        $this->assertSame(WeekendCalendar::class, $calendar::class);
    }

    public function testTheServiceRefusesAClassThatIsNoCalendar(): void
    {
        $config         = new CalendarConfig();
        $config->driver = stdClass::class;
        Factories::injectMock('config', CalendarConfig::class, $config);

        $this->expectException(UnexpectedValueException::class);

        service('workingDayCalendar', false);
    }

    private function calendar(string $weekendDays = '6,7'): WeekendCalendar
    {
        $config              = new CalendarConfig();
        $config->weekendDays = $weekendDays;

        return new WeekendCalendar($config);
    }
}
