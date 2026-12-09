<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use IgniterShop\Languages\Libraries\TableTranslationCoverage;

/**
 * Options (size, colour, …) without a translated name.
 */
class OptionCoverage extends TableTranslationCoverage
{
    protected string $table            = 'options';
    protected string $translationTable = 'option_translations';
    protected string $foreignKey       = 'option_id';
    protected string $label            = 'Catalog.coverage.options';
    protected ?string $route           = 'admin-catalog-options';
}
