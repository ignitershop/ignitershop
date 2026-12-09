<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Model;
use IgniterShop\Catalog\Entities\OptionValue;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;
use Override;

class OptionValueModel extends Model
{
    use HasTranslations;
    use SignalsChanges;

    protected $table           = 'option_values';
    protected $primaryKey      = 'id';
    protected $returnType      = OptionValue::class;
    protected $useTimestamps   = true;
    protected $allowedFields   = ['option_id', 'code', 'swatch', 'position'];
    protected $validationRules = [
        'id'        => 'permit_empty|is_natural_no_zero',
        'option_id' => 'required|is_natural_no_zero|is_not_unique[options.id]',
        'code'      => ['label' => 'Catalog.fields.code', 'rules' => 'required|max_length[64]|regex_match[/^[a-z0-9_-]+$/]'],
        'swatch'    => 'permit_empty|regex_match[/^#[0-9a-f]{6}$/]',
        'position'  => 'permit_empty|integer',
    ];

    #[Override]
    protected function initialize(): void
    {
        $this->initTranslations(OptionValueTranslationModel::class);
        $this->initChangeEvents('catalog.optionChanged');
    }
}
