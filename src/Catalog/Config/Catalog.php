<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Catalog\Contracts\CatalogSectionInterface;
use IgniterShop\Catalog\Contracts\ProductExtensionInterface;
use IgniterShop\Catalog\Services\SettingsSection;

/**
 * What catalog:export and catalog:import carry besides the catalog, and
 * the product extensions. Domains add to the lists from their
 * Config/Registrar.php:
 *
 *     public static function Catalog(): array
 *     {
 *         return [
 *             'sections' => [PagesSection::class],
 *             'settings' => ['Shop.name' => 'required|max_length[100]'],
 *         ];
 *     }
 */
class Catalog extends BaseConfig
{
    /**
     * Sections of the export besides categories, options and products.
     *
     * @var list<class-string<CatalogSectionInterface>>
     */
    public array $sections = [
        SettingsSection::class,
    ];

    /**
     * The settings the `settings` section exports and imports, as
     * `Class.property` => validation rules for an imported value (CI4
     * rules; `required` is ignored, an empty value removes the stored one).
     * A key ending in `[]` holds a list; its rules apply to every item.
     *
     * Opt-in on purpose: only what is listed here leaves the shop. Never
     * list credentials, API keys or the mail settings; an export is a
     * folder of plain files that gets copied around.
     *
     * @var array<string, string>
     */
    public array $settings = [];

    /**
     * Product extensions: attributes another domain or an add-on adds to
     * every product, with their admin fields, export, import, copy and
     * storefront values (Contracts\ProductExtensionInterface, resolved by
     * `service('productExtensions')`). A class name or
     * `['class' => …, 'order' => 10]`; lower order first in the form.
     *
     * @var list<array{class: class-string<ProductExtensionInterface>, order?: int}|class-string<ProductExtensionInterface>>
     */
    public array $productExtensions = [];

    /**
     * One instance of each registered section; a class that is not a
     * section is skipped.
     *
     * @return list<CatalogSectionInterface>
     */
    public function sectionInstances(): array
    {
        $instances = [];

        foreach (array_unique($this->sections) as $class) {
            $section = class_exists($class) ? new $class() : null;

            if ($section instanceof CatalogSectionInterface) {
                $instances[] = $section;
            }
        }

        return $instances;
    }
}
