<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use IgniterShop\Languages\Libraries\TableTranslationCoverage;

/**
 * Categories without a translation, hidden ones included (they may be shown later).
 */
class CategoryCoverage extends TableTranslationCoverage
{
    protected string $table            = 'categories';
    protected string $translationTable = 'category_translations';
    protected string $foreignKey       = 'category_id';
    protected string $label            = 'Catalog.coverage.categories';
    protected ?string $route           = 'admin-catalog-categories';
}
