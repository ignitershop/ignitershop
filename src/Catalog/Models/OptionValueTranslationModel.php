<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use Override;

class OptionValueTranslationModel extends TranslationModel
{
    use SignalsChanges;

    protected $table           = 'option_value_translations';
    protected $allowedFields   = ['option_value_id', 'locale', 'name'];
    protected $validationRules = [
        'option_value_id' => 'required|is_natural_no_zero',
        'name'            => ['label' => 'Catalog.fields.name', 'rules' => 'required|max_length[191]'],
    ];

    #[Override]
    protected function initialize(): void
    {
        parent::initialize();
        $this->initChangeEvents('catalog.optionChanged', 'option_value_id');
    }
}
