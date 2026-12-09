<?php

declare(strict_types=1);

namespace Config;

/**
 * Paths of the throwaway test application. src/Testing/bootstrap.php copies
 * this app/ folder to build/testapp/app of the package under test, so
 * __DIR__ is <package>/build/testapp/app/Config at run time.
 */
class Paths
{
    public string $systemDirectory   = __DIR__ . '/../../../../vendor/codeigniter4/framework/system';
    public string $appDirectory      = __DIR__ . '/..';
    public string $writableDirectory = __DIR__ . '/../../writable';
    public string $testsDirectory    = __DIR__ . '/../../../../tests';
    public string $viewDirectory     = __DIR__ . '/../Views';

    /**
     * Where the .env with the test database connection is: the package
     * root, or the installation the package is developed in (bootstrap).
     */
    public string $envDirectory = IGNITERSHOP_ENV_DIRECTORY;
}
