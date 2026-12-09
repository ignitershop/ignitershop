<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Services;

use CodeIgniter\Events\Events;

/**
 * Which languages the shop runs in.
 *
 * - available(): every language the installation supports
 *   (`App::$supportedLocales`), the default one first;
 * - enabled(): the default one and those the admin switched on
 *   (`setting('Languages.enabled')`), in the order of available().
 *
 * Admin forms offer the enabled languages for translations; data stays
 * valid for every available one, so switching a language off keeps its
 * texts for later.
 */
class ShopLanguages
{
    public function default(): string
    {
        return config('App')->defaultLocale;
    }

    /**
     * @return list<string>
     */
    public function available(): array
    {
        $default = $this->default();
        $others  = array_values(array_filter(
            array_unique(config('App')->supportedLocales),
            static fn (string $locale): bool => $locale !== $default,
        ));
        sort($others);

        return [$default, ...$others];
    }

    /**
     * @return list<string>
     */
    public function enabled(): array
    {
        $chosen = setting('Languages.enabled');
        $chosen = is_array($chosen) ? $chosen : [];

        return array_values(array_filter(
            $this->available(),
            fn (string $locale): bool => $locale === $this->default() || in_array($locale, $chosen, true),
        ));
    }

    /**
     * Enabled languages besides the default one.
     *
     * @return list<string>
     */
    public function additional(): array
    {
        return array_values(array_diff($this->enabled(), [$this->default()]));
    }

    public function isEnabled(string $locale): bool
    {
        return in_array($locale, $this->enabled(), true);
    }

    /**
     * Switches on exactly these languages besides the default one. Unknown
     * ones are ignored. Fires `settings.saved` (group `Languages`, key
     * `enabled` with the comma-separated locales) like every settings save.
     *
     * @param list<string> $locales
     */
    public function enable(array $locales): void
    {
        $before = $this->additional();
        $valid  = array_values(array_intersect($this->available(), $locales));

        setting('Languages.enabled', array_values(array_diff($valid, [$this->default()])));

        Events::trigger('settings.saved', 'Languages', ['enabled' => implode(',', $before)], ['enabled' => implode(',', $this->additional())]);
    }
}
