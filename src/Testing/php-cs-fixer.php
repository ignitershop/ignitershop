<?php

declare(strict_types=1);

/*
 * The coding standard shared by IgniterShop and the packages built on it
 * (add-ons, country packs): CodeIgniter's (codeigniter4/devkit) without
 * overrides. A package's .php-cs-fixer.dist.php builds its Finder and hands
 * it over:
 *
 *     return (require __DIR__ . '/vendor/ignitershop/ignitershop/src/Testing/php-cs-fixer.php')($finder);
 */

use CodeIgniter\CodingStandard\CodeIgniter4;
use Nexus\CsConfig\Factory;
use PhpCsFixer\ConfigInterface;
use PhpCsFixer\Finder;

return static function (Finder $finder): ConfigInterface {
    $overrides = [];

    $options = [
        'finder'    => $finder,
        'cacheFile' => 'build/.php-cs-fixer.cache',
    ];

    return Factory::create(new CodeIgniter4(), $overrides, $options)->forProjects();
};
