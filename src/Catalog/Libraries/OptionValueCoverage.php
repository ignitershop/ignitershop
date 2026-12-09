<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use IgniterShop\Languages\Libraries\TableTranslationCoverage;

/**
 * Option values (S, M, red, …) without a translated name.
 */
class OptionValueCoverage extends TableTranslationCoverage
{
    protected string $table            = 'option_values';
    protected string $translationTable = 'option_value_translations';
    protected string $foreignKey       = 'option_value_id';
    protected string $label            = 'Catalog.coverage.optionValues';
    protected ?string $route           = 'admin-catalog-options';
}
