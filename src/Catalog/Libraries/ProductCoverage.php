<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Languages\Libraries\TableTranslationCoverage;
use Override;

/**
 * Products without a translation; archived and deleted ones need none.
 */
class ProductCoverage extends TableTranslationCoverage
{
    protected string $table            = 'products';
    protected string $translationTable = 'product_translations';
    protected string $foreignKey       = 'product_id';
    protected string $label            = 'Catalog.coverage.products';
    protected ?string $route           = 'admin-catalog-products';

    /**
     * @param BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    #[Override]
    protected function narrow(BaseBuilder $builder): BaseBuilder
    {
        return $builder->where('deleted_at')->where('status !=', 'archived');
    }

    /**
     * The product list filtered to the untranslated ones.
     */
    #[Override]
    protected function url(string $locale): string
    {
        return url_to('admin-catalog-products') . '?missing=' . rawurlencode($locale);
    }
}
