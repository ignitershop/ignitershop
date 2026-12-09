<?php

declare(strict_types=1);

/*
 * Psalm's autoloader in IgniterShop or a package built on it (add-ons,
 * country packs), analysed on its own: the throwaway application and the
 * framework (analysis.php), then the helper files, which Psalm does not
 * find by itself. A package's psalm.xml points its `autoloader` at this
 * file (vendor/ignitershop/ignitershop/src/Testing/psalm_autoload.php).
 */
require_once __DIR__ . '/analysis.php';

$helperDirs = [
    ROOTPATH . 'vendor/codeigniter4/framework/system/Helpers',
    ROOTPATH . 'vendor/codeigniter4/settings/src/Helpers',
    ROOTPATH . 'vendor/codeigniter4/shield/src/Helpers',
    // Helpers of every IgniterShop domain (Core's included), loaded with helper('<name>')
    ...glob(IGNITERSHOP_PATH . 'src/*/Helpers', GLOB_ONLYDIR) ?: [],
];

foreach ($helperDirs as $dir) {
    if (! is_dir($dir)) {
        continue;
    }

    foreach (glob($dir . '/*_helper.php') ?: [] as $filePath) {
        require_once realpath($filePath);
    }
}

unset($helperDirs, $dir, $filePath);
