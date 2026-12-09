# Working days

Some deadlines must not end on a day of rest, and some times are counted in working days. Which days are worked depends on the country, so the platform asks a **calendar** and never counts weekdays itself.

```php
$calendar = service('workingDayCalendar'); // IgniterShop\Core\Contracts\WorkingDayCalendarInterface

$calendar->isWorkingDay($day);        // neither a weekend day nor a public holiday
$calendar->nextWorkingDay($day);      // the day itself, or the first working day after it
$calendar->addWorkingDays($day, 10);  // ten working days later
```

All three take and return a `CodeIgniter\I18n\Time`. Only the calendar date counts; the returned time keeps the time of day and the timezone of the argument.

Today the Returns domain uses it to move the end of the withdrawal period off a day of rest ([Withdrawals and complaints](returns.md)). Lead times of made-to-order products and production times of quotes are shown to the customer as a number of working days and are not turned into dates.

## Configuration

`IgniterShop\Core\Config\Calendar`, overridable in `.env` with the prefix `calendar.`:

| Setting | Default | Meaning |
|---|---|---|
| `driver` | `IgniterShop\Core\Libraries\WeekendCalendar` | the calendar class behind `service('workingDayCalendar')` |
| `weekendDays` | `6,7` | weekend days as ISO-8601 numbers (1 Monday … 7 Sunday), separated by commas; `5,6` for a Friday and Saturday weekend, empty for none. At least one day of the week must stay a working day. |

The default calendar, `WeekendCalendar`, knows the weekend only: **the platform has no public holidays of any country**.

## A country's calendar

Public holidays come from a [country pack](country-packs.md) or from the installation: a class that implements `WorkingDayCalendarInterface`, can be created without constructor arguments, and is named in `Calendar::$driver`.

The short way is to extend `WeekendCalendar` and say which days are public holidays. The weekend (still configurable) and the counting are inherited:

```php
namespace Acme\Austria\Calendar;

use CodeIgniter\I18n\Time;
use IgniterShop\Core\Libraries\WeekendCalendar;

final class AustrianCalendar extends WeekendCalendar
{
    public function isHoliday(Time $day): bool
    {
        return in_array($day->format('m-d'), ['01-01', '01-06', '05-01', '08-15', '10-26', '11-01', '12-08', '12-25', '12-26'], true)
            || $this->isMovableHoliday($day);
    }
}
```

A pack sets it from its Registrar (a string key, so it replaces the default):

```php
namespace Acme\Austria\Config;

class Registrar
{
    public static function Calendar(): array
    {
        return ['driver' => \Acme\Austria\Calendar\AustrianCalendar::class];
    }
}
```

An installation without a pack sets `calendar.driver` in `.env` or in its own `app/Config/Registrar.php`. `service('workingDayCalendar')` throws an `UnexpectedValueException` when the class is not a calendar.

The Slovak pack's `IgniterShop\Slovakia\Calendar\SlovakCalendar` is the reference: fixed days of rest, Easter computed, and the days suspended in single years.

## Rules for code

- Ask `service('workingDayCalendar')`; never a concrete calendar, never `format('N') < 6`.
- A class that computes a deadline takes the calendar as an optional constructor argument, so a test can pass one.
- A test that depends on which days are worked pins the calendar: `new WeekendCalendar($config)` with `weekendDays` set in the test, or `Services::injectMock('workingDayCalendar', …)`. It then passes with and without a country pack.
