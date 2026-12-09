<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Model;
use IgniterShop\Catalog\Entities\Option;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;
use Override;

class OptionModel extends Model
{
    use HasTranslations;

    protected $table           = 'options';
    protected $primaryKey      = 'id';
    protected $returnType      = Option::class;
    protected $useTimestamps   = true;
    protected $allowedFields   = ['code', 'position'];
    protected $validationRules = [
        'id'       => 'permit_empty|is_natural_no_zero',
        'code'     => ['label' => 'Catalog.fields.code', 'rules' => 'required|max_length[64]|regex_match[/^[a-z0-9_-]+$/]|is_unique[options.code,id,{id}]'],
        'position' => 'permit_empty|integer',
    ];

    #[Override]
    protected function initialize(): void
    {
        $this->initTranslations(OptionTranslationModel::class);
    }
}
