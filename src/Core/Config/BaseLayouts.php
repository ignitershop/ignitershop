<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use Tatter\Layouts\Config\Layouts;

/**
 * The platform's layouts, for tatter/layouts: views extend
 * `config('Layouts')->shop` (storefront), `->account` (the customer
 * account) or `->admin` (Tabler).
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

    /**
     * The customer account layout (navigation on the left, a `content`
     * section), for views of other domains that live in the account.
     * They pass `active`, the navigation key of the page.
     */
    public string $account = 'IgniterShop\Account\Views\Shop\layout';
}
