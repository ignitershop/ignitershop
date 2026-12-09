<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Config\Services;
use CodeIgniter\Settings\Config\Settings as SettingsConfig;
use CodeIgniter\Settings\Settings;

/**
 * For unit tests of code that reads setting(): the settings service keeps
 * values in memory (codeigniter4/settings' array handler), so the test
 * needs no database. Values not set fall back to the config defaults.
 */
trait InMemorySettings
{
    protected function useInMemorySettings(): void
    {
        $config           = new SettingsConfig();
        $config->handlers = ['array'];

        Services::injectMock('settings', new Settings($config));
    }

    protected function restoreSettings(): void
    {
        Services::resetSingle('settings');
    }
}
