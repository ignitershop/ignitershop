<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Catalog\Contracts\MetaSuggesterInterface;
use IgniterShop\Catalog\Libraries\DefaultMetaSuggester;

/**
 * Search result texts of catalog pages (categories, products).
 *
 * Override in `.env`, e.g. `seo.titleLength = 65`.
 */
class Seo extends BaseConfig
{
    /**
     * @var class-string<MetaSuggesterInterface>
     */
    public string $suggester = DefaultMetaSuggester::class;

    /**
     * Longest title a search result shows without cutting it, in characters.
     */
    public int $titleLength = 60;

    /**
     * Longest meta description a search result shows, in characters.
     */
    public int $descriptionLength = 160;

    /**
     * The site name added to titles ("Hats | Shop"). Empty: the shop name
     * from the settings (`Shop.name`), if any.
     */
    public string $siteName = '';

    public function makeSuggester(): MetaSuggesterInterface
    {
        $class = $this->suggester;

        return new $class($this);
    }
}
