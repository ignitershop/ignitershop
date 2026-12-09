<?php

declare(strict_types=1);

namespace IgniterShop\Core\Contracts;

use CodeIgniter\I18n\Time;
use InvalidArgumentException;

/**
 * Which days the shop's country works on, for deadlines and lead times
 * counted in working days or moved off a day of rest.
 *
 * The platform's default knows weekends only (WeekendCalendar). A country
 * pack or an installation adds public holidays with its own implementation,
 * named in IgniterShop\Core\Config\Calendar::$driver. Code asks for the
 * configured one with service('workingDayCalendar'), never for a concrete
 * class.
 *
 * Contract:
 * - only the calendar date of the given Time counts, in its own timezone;
 * - the returned Time keeps the time of day and the timezone of the
 *   argument, which is never modified;
 * - an implementation is created without constructor arguments and must
 *   always have a working day ahead (no endless run of days of rest).
 */
interface WorkingDayCalendarInterface
{
    /**
     * Whether the day is a working day: neither a weekend day nor a
     * public holiday.
     */
    public function isWorkingDay(Time $day): bool;

    /**
     * The day itself when it is a working day, otherwise the first working
     * day after it.
     */
    public function nextWorkingDay(Time $day): Time;

    /**
     * The working day $days working days after $day. Counting starts on
     * the following day and skips days of rest, so the result is always a
     * working day; with 0 it is nextWorkingDay($day).
     *
     * @throws InvalidArgumentException when $days is negative
     */
    public function addWorkingDays(Time $day, int $days): Time;
}
