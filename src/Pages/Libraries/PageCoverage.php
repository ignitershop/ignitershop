<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Languages\Libraries\TableTranslationCoverage;
use Override;

/**
 * Published pages without a translation.
 */
class PageCoverage extends TableTranslationCoverage
{
    protected string $table            = 'pages';
    protected string $translationTable = 'page_translations';
    protected string $foreignKey       = 'page_id';
    protected string $label            = 'Pages.coverage.pages';
    protected ?string $route           = 'admin-pages';

    /**
     * @param BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    #[Override]
    protected function narrow(BaseBuilder $builder): BaseBuilder
    {
        return $builder->where('is_published', 1);
    }
}
