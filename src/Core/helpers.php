<?php

declare(strict_types=1);

/*
 * The helper functions IgniterShop uses everywhere: its own (dev, field,
 * icon, money, slot) and those of Shield (auth) and Settings (setting).
 *
 * Composer loads this file with the autoloader (`autoload.files` in
 * composer.json), so they exist in web requests, spark commands and tests
 * alike and an installation lists nothing in Config\Autoload::$helpers.
 * The files only declare functions, each guarded by function_exists(), so
 * loading them before the framework has booted is safe.
 */

use Composer\InstalledVersions;

require_once __DIR__ . '/Helpers/dev_helper.php';
require_once __DIR__ . '/Helpers/field_helper.php';
require_once __DIR__ . '/Helpers/icon_helper.php';
require_once __DIR__ . '/Helpers/money_helper.php';
require_once __DIR__ . '/Helpers/slot_helper.php';

require_once InstalledVersions::getInstallPath('codeigniter4/shield') . '/src/Helpers/auth_helper.php';
require_once InstalledVersions::getInstallPath('codeigniter4/settings') . '/src/Helpers/setting_helper.php';
