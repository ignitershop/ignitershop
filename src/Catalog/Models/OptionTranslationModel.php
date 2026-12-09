<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

class OptionTranslationModel extends TranslationModel
{
    protected $table           = 'option_translations';
    protected $allowedFields   = ['option_id', 'locale', 'name'];
    protected $validationRules = [
        'option_id' => 'required|is_natural_no_zero',
        'name'      => ['label' => 'Catalog.fields.name', 'rules' => 'required|max_length[191]'],
    ];
}
