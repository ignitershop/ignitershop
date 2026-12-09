<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers\Admin;

use IgniterShop\Shop\Services\AboutSettings;
use IgniterShop\Shop\Services\ContentSettings;

/**
 * Settings › About us: the storefront page about the shop and its people.
 */
class AboutSettingsController extends ContentSettingsController
{
    protected function settings(): ContentSettings
    {
        return new AboutSettings();
    }

    protected function route(): string
    {
        return 'admin-about-settings';
    }

    protected function previewUrl(): string
    {
        return url_to('about');
    }
}
