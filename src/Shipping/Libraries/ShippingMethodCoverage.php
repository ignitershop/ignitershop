<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Languages\Libraries\TableTranslationCoverage;
use Override;

/**
 * Active shipping methods without a translated name (shown at checkout).
 */
class ShippingMethodCoverage extends TableTranslationCoverage
{
    protected string $table            = 'shipping_methods';
    protected string $translationTable = 'shipping_method_translations';
    protected string $foreignKey       = 'shipping_method_id';
    protected string $label            = 'Shipping.coverage.methods';
    protected ?string $route           = 'admin-shipping-methods';

    /**
     * @param BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    #[Override]
    protected function narrow(BaseBuilder $builder): BaseBuilder
    {
        return $builder->where('is_active', 1);
    }
}
