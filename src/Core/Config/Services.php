<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Language\Language as BaseLanguage;
use IgniterShop\Core\Config\Calendar as CalendarConfig;
use IgniterShop\Core\Contracts\WorkingDayCalendarInterface;
use IgniterShop\Core\Libraries\Language;
use Locale;
use UnexpectedValueException;

class Services extends BaseService
{
    /**
     * The language service behind lang(): the framework's, reading the
     * language files of the namespaces in Texts::$overrides last (see
     * IgniterShop\Core\Libraries\Language).
     */
    public static function language(?string $locale = null, bool $getShared = true): BaseLanguage
    {
        if ($getShared) {
            return static::getSharedInstance('language', $locale)->setLocale($locale);
        }

        if ($locale === null || $locale === '') {
            $request = service('request');
            $locale  = $request instanceof IncomingRequest ? $request->getLocale() : Locale::getDefault();
        }

        return new Language($locale);
    }

    /**
     * The calendar of working days named in Calendar::$driver.
     */
    public static function workingDayCalendar(bool $getShared = true): WorkingDayCalendarInterface
    {
        if ($getShared) {
            return static::getSharedInstance('workingDayCalendar');
        }

        $class    = config(CalendarConfig::class)->driver;
        $calendar = class_exists($class) ? new $class() : null;

        if (! $calendar instanceof WorkingDayCalendarInterface) {
            throw new UnexpectedValueException('Calendar::$driver must name a class implementing ' . WorkingDayCalendarInterface::class . ', got "' . $class . '".');
        }

        return $calendar;
    }
}
