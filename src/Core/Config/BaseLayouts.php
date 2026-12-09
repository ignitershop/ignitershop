<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use Tatter\Layouts\Config\Layouts;

/**
 * The platform's two layouts, for tatter/layouts: views extend
 * `config('Layouts')->shop` (storefront) or `->admin` (Tabler).
 *
 * An installation's `app/Config/Layouts.php` extends this class, so the
 * layouts come from the platform:
 *
 *     namespace Config;
 *
 *     class Layouts extends \IgniterShop\Core\Config\BaseLayouts
 *     {
 *     }
 *
 * Replacing a layout means overriding its property there.
 */
class BaseLayouts extends Layouts
{
    public string $shop  = 'IgniterShop\Core\Views\Layouts\shop';
    public string $admin = 'IgniterShop\Admin\Views\Layouts\admin';
}
