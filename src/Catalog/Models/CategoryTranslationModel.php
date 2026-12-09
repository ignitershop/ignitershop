<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use IgniterShop\Audit\Models\Auditable;
use Override;

class CategoryTranslationModel extends TranslationModel
{
    use Auditable;
    use SignalsChanges;

    protected $table                      = 'category_translations';
    protected ?string $slugRedirectsTable = 'category_slug_redirects';
    protected $allowedFields              = [
        'category_id',
        'locale',
        'name',
        'slug',
        'description',
        'meta_title',
        'meta_description',
    ];
    protected $validationRules = [
        'category_id'      => 'required|is_natural_no_zero',
        'name'             => ['label' => 'Catalog.fields.name', 'rules' => 'required|max_length[191]'],
        'slug'             => ['label' => 'Catalog.fields.slug', 'rules' => 'required|max_length[191]|' . ProductTranslationModel::SLUG_RULE],
        'description'      => ['label' => 'Catalog.fields.description', 'rules' => 'permit_empty|max_length[65535]'],
        'meta_title'       => ['label' => 'Catalog.fields.meta_title', 'rules' => 'permit_empty|max_length[191]'],
        'meta_description' => ['label' => 'Catalog.fields.meta_description', 'rules' => 'permit_empty|max_length[255]'],
    ];
    protected $validationMessages = [
        'slug' => ['regex_match' => 'Catalog.validation.slug'],
    ];

    #[Override]
    protected function initialize(): void
    {
        parent::initialize();
        $this->initAuditable('category', 'category_id', 'locale');
        $this->initChangeEvents('catalog.categoryChanged', 'category_id');
    }
}
