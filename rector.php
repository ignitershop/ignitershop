<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;

return static function (RectorConfig $rectorConfig): void {
    // The rules every IgniterShop package shares
    $rectorConfig->import(__DIR__ . '/src/Testing/rector.php');

    // The paths to refactor (can also be supplied with CLI arguments)
    $rectorConfig->paths([
        __DIR__ . '/src/',
        __DIR__ . '/tests/',
    ]);

    // Include Composer's autoload - required for global execution, remove if running locally
    $rectorConfig->autoloadPaths([
        __DIR__ . '/vendor/autoload.php',
    ]);

    // Do you need to include constants, class aliases, or a custom autoloader?
    $rectorConfig->bootstrapFiles([
        __DIR__ . '/src/Testing/analysis.php',
    ]);

    // Are there files or rules you need to skip?
    $rectorConfig->skip([
        __DIR__ . '/src/Testing/app',
        __DIR__ . '/src/*/Views/**',
        __DIR__ . '/src/Testing/php-cs-fixer.php',
        __DIR__ . '/src/Testing/rector.php',

        // A slot passes the same parameters to every cell it renders
        RemoveUnusedPublicMethodParameterRector::class => [
            __DIR__ . '/src/*/Cells/*',
        ],
    ]);
};
