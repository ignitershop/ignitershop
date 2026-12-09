<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Config;

use CodeIgniter\Config\BaseService;
use IgniterShop\Shop\Libraries\PageAlternates;

class Services extends BaseService
{
    /**
     * The current page's URL in each language, for the language switcher.
     */
    public static function pageAlternates(bool $getShared = true): PageAlternates
    {
        if ($getShared) {
            /** @var PageAlternates */
            return static::getSharedInstance('pageAlternates');
        }

        return new PageAlternates();
    }
}
