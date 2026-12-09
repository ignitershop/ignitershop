<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Validation;

use IgniterShop\Shop\Services\MenuSettings;
use JsonException;

/**
 * Validation rules of the storefront settings.
 *
 * @internal
 */
final class ShopRules
{
    /**
     * The header menu as stored in `Shop.menu`: JSON of at most
     * MenuSettings::ROWS entries, each one MenuSettings accepts as it is
     * (a label, an https link or a path on the site).
     *
     * @param-out string $error
     */
    public function valid_menu(?string $str = null, ?string &$error = null): bool
    {
        $line  = lang('Shop.menuAdmin.invalid');
        $error = is_string($line) ? $line : 'Shop.menuAdmin.invalid';

        if ($str === null || $str === '') {
            return true;
        }

        try {
            $rows = json_decode($str, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > MenuSettings::ROWS) {
            return false;
        }

        $menu    = new MenuSettings();
        $entries = $menu->normalize($rows);

        return count($entries) === count($rows) && $menu->validate($entries) === [];
    }
}
