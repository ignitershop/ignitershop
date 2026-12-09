<?php

use PhpCsFixer\Finder;

$finder = Finder::create()
    ->files()
    ->in([
        __DIR__ . '/src/',
        __DIR__ . '/tests/',
    ])
    ->exclude([
        'build',
        'Views',
    ])
    ->append([
        __FILE__,
        __DIR__ . '/rector.php',
    ]);

// The coding standard every IgniterShop package shares
return (require __DIR__ . '/src/Testing/php-cs-fixer.php')($finder);
