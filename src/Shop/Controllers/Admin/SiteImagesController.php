<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers\Admin;

use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Shop\Services\SiteImages;

/**
 * The pictures uploaded for the shop's pages, to pick one for an image
 * field (`imageField` loads the list with htmx); a plain request gets the
 * same list as a page.
 */
class SiteImagesController extends BaseController
{
    public function index(): string
    {
        $data = ['pictures' => (new SiteImages())->library()];

        if ($this->wantsFragment()) {
            return view('IgniterShop\Shop\Views\Admin\_site_images', $data);
        }

        return view('IgniterShop\Shop\Views\Admin\site_images', $data);
    }
}
