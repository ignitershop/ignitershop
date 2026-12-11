<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Shop\Services\ShopSettings;

// The shop's settings changed outside Settings › Shop (catalog:import):
// refresh the cached name and logo the error pages show.
Events::on('settings.saved', static function (string $group = ''): void {
    if ($group === 'Shop') {
        (new ShopSettings())->cacheForErrorPages();
    }
});
