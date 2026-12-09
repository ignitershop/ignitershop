<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers\Admin;

use IgniterShop\Shop\Services\ContentSettings;
use IgniterShop\Shop\Services\HomeSettings;

/**
 * Settings › Home page: the texts, photos and sections of the storefront
 * home page.
 */
class HomeSettingsController extends ContentSettingsController
{
    protected function settings(): ContentSettings
    {
        return new HomeSettings();
    }

    protected function route(): string
    {
        return 'admin-home-settings';
    }

    protected function previewUrl(): string
    {
        return url_to('home');
    }
}
