<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Core\Libraries\WeekendCalendar;

/**
 * Working days and days of rest of the country the shop sells from.
 * Deadlines that must not end on a day of rest (the withdrawal period)
 * are moved with the calendar named here: service('workingDayCalendar').
 */
class Calendar extends BaseConfig
{
    /**
     * The calendar: a WorkingDayCalendarInterface created without
     * constructor arguments. The default knows weekends only; a country
     * pack sets one with the country's public holidays from its Registrar,
     * an installation may set its own (`.env`: `calendar.driver`).
     *
     * @var class-string
     */
    public string $driver = WeekendCalendar::class;

    /**
     * Weekend days as ISO-8601 numbers (1 Monday … 7 Sunday), separated by
     * commas: Saturday and Sunday by default, `5,6` for a Friday and
     * Saturday weekend (`.env`: `calendar.weekendDays = 5,6`). A string, so
     * a Registrar or `.env` replaces the days instead of adding to them.
     */
    public string $weekendDays = '6,7';
}
