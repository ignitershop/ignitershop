<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Languages\Libraries\TableTranslationCoverage;
use Override;

/**
 * Active discounts without a translated name (shown in the cart and on invoices).
 */
class DiscountCoverage extends TableTranslationCoverage
{
    protected string $table            = 'discounts';
    protected string $translationTable = 'discount_translations';
    protected string $foreignKey       = 'discount_id';
    protected string $label            = 'Discounts.coverage.discounts';
    protected ?string $route           = 'admin-discounts';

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
