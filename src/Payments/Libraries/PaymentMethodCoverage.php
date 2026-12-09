<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Languages\Libraries\TableTranslationCoverage;
use Override;

/**
 * Active payment methods without a translated name (shown at checkout).
 */
class PaymentMethodCoverage extends TableTranslationCoverage
{
    protected string $table            = 'payment_methods';
    protected string $translationTable = 'payment_method_translations';
    protected string $foreignKey       = 'payment_method_id';
    protected string $label            = 'Payments.coverage.methods';
    protected ?string $route           = 'admin-payment-methods';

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
