<?php

declare(strict_types=1);

use CodeIgniter\Publisher\Publisher;
use Composer\InstalledVersions;
use IgniterShop\Testing\LocalEnv;

/*
 * Test bootstrap of IgniterShop, and of a package built on it (an add-on
 * or a country pack), run on its own, without an installation. PHPUnit's
 * `bootstrap` points here: `src/Testing/bootstrap.php` in IgniterShop,
 * `vendor/ignitershop/ignitershop/src/Testing/bootstrap.php` in an add-on.
 *
 * The package under test is the Composer root package. In its build/testapp
 * this builds a throwaway CodeIgniter application: the framework's starter
 * app/ with IgniterShop's overrides from src/Testing/app on top (layouts,
 * locale, route_to()), then the package's own from tests/_app/app if it
 * has that folder, a writable/ and a public/ with the published front-end
 * assets. Then it hands over to the framework's test bootstrap.
 *
 * The test database connection comes from a .env in the package root;
 * without one, while the package is developed inside an installation
 * (packages/<name>), the installation's .env.
 */

// The root package of the Composer installation that has IgniterShop:
// tools such as PHPStan and Rector bring installations of their own.
$packageRoot = null;

foreach (InstalledVersions::getAllRawData() as $installed) {
    if (isset($installed['versions']['ignitershop/ignitershop'])) {
        $packageRoot = rtrim((string) realpath($installed['root']['install_path']), '\/') . DIRECTORY_SEPARATOR;
        break;
    }
}

if ($packageRoot === null) {
    fwrite(STDERR, "IgniterShop is not installed: run composer install in the package first.\n");

    exit(1);
}

unset($installed);

$platformRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
$testApp      = $packageRoot . 'build' . DIRECTORY_SEPARATOR . 'testapp' . DIRECTORY_SEPARATOR;
$starterApp   = $packageRoot . 'vendor/codeigniter4/framework/app';

if (! is_dir($starterApp)) {
    fwrite(STDERR, "Run composer install in the package first.\n");

    exit(1);
}

$copyTree = static function (string $from, string $to) use (&$copyTree): void {
    if (! is_dir($to)) {
        mkdir($to, 0o775, true);
    }

    foreach (new DirectoryIterator($from) as $item) {
        if ($item->isDot()) {
            continue;
        }

        $target = $to . DIRECTORY_SEPARATOR . $item->getFilename();

        if ($item->isDir()) {
            $copyTree($item->getPathname(), $target);
        } else {
            copy($item->getPathname(), $target);
        }
    }
};

$removeTree = static function (string $path) use (&$removeTree): void {
    if (! is_dir($path)) {
        return;
    }

    foreach (new DirectoryIterator($path) as $item) {
        if ($item->isDot()) {
            continue;
        }

        $item->isDir() && ! $item->isLink() ? $removeTree($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($path);
};

// app/ is rebuilt on every test run, so a changed override always applies.
// The static analysis tools load this file in parallel workers, which must
// not rebuild it under each other: they reuse the one that is there.
// A lock keeps a worker from reading an application another one is still
// copying; the marker is written last, once it is complete.
if (! is_dir($testApp)) {
    @mkdir($testApp, 0o775, true);
}

$lock = fopen($testApp . '.lock', 'cb');
flock($lock, LOCK_EX);

if (! defined('IGNITERSHOP_STATIC_ANALYSIS') || ! is_file($testApp . 'app/.built')) {
    $removeTree($testApp . 'app');
    $copyTree($starterApp, $testApp . 'app');
    $copyTree(__DIR__ . '/app', $testApp . 'app');

    if (is_dir($packageRoot . 'tests/_app/app')) {
        $copyTree($packageRoot . 'tests/_app/app', $testApp . 'app');
    }

    touch($testApp . 'app/.built');
}

flock($lock, LOCK_UN);
fclose($lock);
unset($lock);

foreach (['writable/cache', 'writable/logs', 'writable/session', 'writable/uploads', 'writable/debugbar', 'public/media'] as $directory) {
    if (! is_dir($testApp . $directory)) {
        mkdir($testApp . $directory, 0o775, true);
    }
}

unset($copyTree, $removeTree, $starterApp, $directory);

define('HOMEPATH', $packageRoot);
define('ROOTPATH', $packageRoot);
define('CONFIGPATH', $testApp . 'app' . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR);
define('PUBLICPATH', $testApp . 'public' . DIRECTORY_SEPARATOR);
define('TESTPATH', $packageRoot . 'tests' . DIRECTORY_SEPARATOR);

// Where IgniterShop is: the package itself, or vendor/ignitershop/ignitershop
// of an add-on. src/Testing/app/Common.php loads its route_to() from here.
define('IGNITERSHOP_PATH', $platformRoot);

$installationRoot = dirname($packageRoot, 2) . DIRECTORY_SEPARATOR;
define(
    'IGNITERSHOP_ENV_DIRECTORY',
    ! is_file($packageRoot . '.env') && is_file($installationRoot . 'spark') && is_file($installationRoot . '.env')
        ? $installationRoot
        : $packageRoot,
);
unset($installationRoot, $platformRoot);

require $packageRoot . 'vendor/codeigniter4/framework/system/Test/bootstrap.php';

// Settings a developer keeps in .env for local work (search, admin colour)
// are dropped, so tests start from the defaults of the config classes. An
// add-on's own bootstrap (a gateway's or a carrier's mock) drops its own
// the same way.
LocalEnv::forget('search', 'admin');

// Static analysis (src/Testing/analysis.php) only needs the application and
// the framework loaded: no published assets and no database.
if (defined('IGNITERSHOP_STATIC_ANALYSIS')) {
    unset($packageRoot, $testApp);

    return;
}

// The layouts render their asset bundles, which need the files on disk:
// the vendor libraries and the platform's own scripts and styles, with the
// package's neutral storefront CSS where no build exists.
foreach (Publisher::discover() as $publisher) {
    $publisher->publish();
}

unset($packageRoot, $testApp, $publisher);

if (LocalEnv::get('database.tests.DBDriver') !== 'MySQLi') {
    fwrite(STDERR, "The tests need MariaDB or MySQL: set the database.tests connection in a .env in the package root (or as database_tests_* environment variables).\n");

    exit(1);
}
