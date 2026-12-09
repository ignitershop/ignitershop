<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use Tatter\Assets\Asset;
use Tatter\Assets\Bundle;

/**
 * @internal
 */
abstract class FrontendBundle extends Bundle
{
    private static ?string $base = null;

    /**
     * Absolute path of the published vendor assets.
     */
    public static function base(): string
    {
        if (self::$base === null) {
            $config     = Asset::config();
            self::$base = $config->directory . $config->vendor;
        }

        return self::$base;
    }

    /**
     * Adds a published vendor asset, relative to public/assets/vendor/.
     */
    final public function addPath(string $path): self
    {
        $this->add(Asset::createFromPath(Asset::config()->vendor . trim($path, DIRECTORY_SEPARATOR)));

        return $this;
    }
}
