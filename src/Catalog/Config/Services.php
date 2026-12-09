<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use CodeIgniter\Config\BaseService;
use IgniterShop\Catalog\Config\RichText as RichTextConfig;
use IgniterShop\Catalog\Contracts\RichTextInterface;
use IgniterShop\Catalog\Libraries\ProductExtensionRegistry;
use UnexpectedValueException;

class Services extends BaseService
{
    /**
     * Renders product and category descriptions: Config\RichText::$renderer,
     * by default Libraries\MarkdownText.
     */
    public static function richText(bool $getShared = true): RichTextInterface
    {
        if ($getShared) {
            return static::getSharedInstance('richText');
        }

        $class    = config(RichTextConfig::class)->renderer;
        $renderer = new $class();

        if (! $renderer instanceof RichTextInterface) {
            throw new UnexpectedValueException('Config\RichText::$renderer must implement ' . RichTextInterface::class . '.');
        }

        return $renderer;
    }

    /**
     * The registered product extensions (Config\Catalog::$productExtensions).
     */
    public static function productExtensions(bool $getShared = true): ProductExtensionRegistry
    {
        if ($getShared) {
            return static::getSharedInstance('productExtensions');
        }

        return new ProductExtensionRegistry();
    }
}
