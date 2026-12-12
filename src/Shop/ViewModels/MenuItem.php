<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * An entry of the storefront header menu: a link, optionally with a panel
 * of links under it. Built by IgniterShop\Shop\Services\MenuSettings from
 * Settings › Menu, or from the top categories when no menu is set.
 *
 * @internal
 */
final readonly class MenuItem
{
    public const string LEFT  = 'left';
    public const string RIGHT = 'right';

    /**
     * @param string|null                                                           $url      null: the label only opens the panel
     * @param bool                                                                  $current  the page itself (aria-current="page")
     * @param list<array{label: string, url: string, current: bool, active?: bool}> $children the panel
     * @param string|null                                                           $allLabel the last link of the panel ("Everything in …"), with $url
     * @param bool                                                                  $active   the page is this entry or a category below it (a section, aria-current="true" unless $current)
     */
    public function __construct(
        public string $label,
        public ?string $url,
        public bool $current = false,
        public array $children = [],
        public string $side = self::LEFT,
        public ?string $allLabel = null,
        public bool $active = false,
    ) {
    }
}
