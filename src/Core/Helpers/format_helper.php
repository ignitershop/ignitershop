<?php

declare(strict_types=1);

use CodeIgniter\I18n\Time;

if (! function_exists('format_date')) {
    /**
     * A date for display in the pattern of the current language
     * (`App.formats.date`): "2026-11-19" => "19. 11. 2026" in Slovak,
     * "19/11/2026" in English. Empty for null, an empty string or a value
     * that is not a date.
     */
    function format_date(DateTimeInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        if (is_string($date)) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date) !== 1) {
                return '';
            }

            $date = Time::parse(substr($date, 0, 10));
        }

        return Time::createFromInstance($date)->toLocalizedString(lang('App.formats.date'));
    }
}
