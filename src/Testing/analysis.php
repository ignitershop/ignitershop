<?php

declare(strict_types=1);

/*
 * Bootstrap of the static analysis tools (PHPStan, Psalm, Rector) run in
 * IgniterShop or an add-on on its own: the throwaway application and the framework, as
 * for the tests, without the published assets and the database.
 */
if (! defined('IGNITERSHOP_STATIC_ANALYSIS')) {
    define('IGNITERSHOP_STATIC_ANALYSIS', true);
}

require_once __DIR__ . '/bootstrap.php';
