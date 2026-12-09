<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Core\Contracts\ShopScriptProviderInterface;

/**
 * What domains add to every page of the storefront layout
 * (IgniterShop\Core\Views\Layouts\shop) without the layout knowing them. A
 * domain appends its entries from its Registrar:
 *
 *     public static function ShopLayout(): array
 *     {
 *         return [
 *             'headCells'       => [['cell' => 'Acme\Chat\Cells\Chat::head', 'order' => 30]],
 *             'bodyCells'       => [['cell' => 'Acme\Chat\Cells\Chat::widget', 'order' => 30]],
 *             'scriptProviders' => [['class' => ChatScripts::class, 'order' => 30]],
 *         ];
 *     }
 *
 * Every list is appended to (Registrar array_merge) and used by `order`
 * (lower first, 100 when left out or when the entry is just the cell or
 * class name), so the page does not depend on the order the domains are
 * discovered in.
 */
class ShopLayout extends BaseConfig
{
    /**
     * View cells (`Class::method`) rendered at the end of <head>, after
     * the page's own head section and before the stylesheets and scripts.
     * In the head, so a boosted navigation keeps what they render.
     *
     * @var list<array{cell: string, order?: int}|string>
     */
    public array $headCells = [];

    /**
     * View cells rendered at the end of <body>, after the footer and
     * before the scripts. In the body, so a boosted navigation brings
     * their current state.
     *
     * @var list<array{cell: string, order?: int}|string>
     */
    public array $bodyCells = [];

    /**
     * Classes that add scripts after the platform's own storefront
     * scripts (ShopScriptsBundle).
     *
     * @var list<array{class: class-string<ShopScriptProviderInterface>, order?: int}|class-string<ShopScriptProviderInterface>>
     */
    public array $scriptProviders = [];
}
