<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Shop\Services\ShopSettings;

// The shop's settings changed outside Settings › Shop (catalog:import):
// refresh the cached name the error pages show.
Events::on('settings.saved', static function (string $group = ''): void {
    if ($group === 'Shop') {
        cache()->save(ShopSettings::CACHE_KEY, (new ShopSettings())->all()['name'], 0);
    }
});
