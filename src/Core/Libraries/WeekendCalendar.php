<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use CodeIgniter\I18n\Time;
use IgniterShop\Core\Config\Calendar as CalendarConfig;
use IgniterShop\Core\Contracts\WorkingDayCalendarInterface;
use InvalidArgumentException;

/**
 * The platform's default calendar: every day is a working day except the
 * weekend days of Calendar::$weekendDays. It knows no public holidays.
 *
 * A country's calendar extends it and overrides isHoliday(); the weekend
 * and the counting come from here.
 */
class WeekendCalendar implements WorkingDayCalendarInterface
{
    /**
     * ISO-8601 numbers of the weekend days (1 Monday … 7 Sunday).
     *
     * @var list<int>
     */
    private readonly array $weekendDays;

    public function __construct(?CalendarConfig $config = null)
    {
        $this->weekendDays = self::parseWeekendDays(($config ?? config(CalendarConfig::class))->weekendDays);
    }

    /**
     * Whether the day is a public holiday on which the country rests.
     * Never here; a country's calendar overrides it.
     */
    public function isHoliday(Time $day): bool
    {
        return false;
    }

    public function isWeekend(Time $day): bool
    {
        return in_array((int) $day->format('N'), $this->weekendDays, true);
    }

    public function isWorkingDay(Time $day): bool
    {
        return ! $this->isWeekend($day) && ! $this->isHoliday($day);
    }

    public function nextWorkingDay(Time $day): Time
    {
        while (! $this->isWorkingDay($day)) {
            $day = $day->addDays(1);
        }

        return $day;
    }

    public function addWorkingDays(Time $day, int $days): Time
    {
        if ($days < 0) {
            throw new InvalidArgumentException('The number of working days must not be negative.');
        }

        for ($left = $days; $left > 0; $left--) {
            $day = $this->nextWorkingDay($day->addDays(1));
        }

        return $this->nextWorkingDay($day);
    }

    /**
     * @return list<int>
     */
    private static function parseWeekendDays(string $setting): array
    {
        $days = [];

        foreach (explode(',', $setting) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            if (! in_array($part, ['1', '2', '3', '4', '5', '6', '7'], true)) {
                throw new InvalidArgumentException('Calendar::$weekendDays takes ISO-8601 day numbers 1 (Monday) to 7 (Sunday), got "' . $part . '".');
            }

            $days[] = (int) $part;
        }

        $days = array_values(array_unique($days));

        if (count($days) > 6) {
            throw new InvalidArgumentException('Calendar::$weekendDays must leave at least one working day in the week.');
        }

        return $days;
    }
}
