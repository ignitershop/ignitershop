<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use IgniterShop\Audit\Models\Auditable;
use Override;

class ProductTranslationModel extends TranslationModel
{
    use Auditable;
    use SignalsChanges;

    /**
     * Lowercase ASCII words joined by single hyphens.
     */
    public const string SLUG_RULE = 'regex_match[/^[a-z0-9]+(?:-[a-z0-9]+)*$/]';

    protected $table                      = 'product_translations';
    protected ?string $slugRedirectsTable = 'product_slug_redirects';
    protected $allowedFields              = [
        'product_id',
        'locale',
        'name',
        'badge',
        'slug',
        'short_description',
        'description',
        'specs',
        'meta_title',
        'meta_description',
        'safety_info',
        'care_instructions',
    ];
    protected $validationRules = [
        'product_id'        => 'required|is_natural_no_zero',
        'name'              => ['label' => 'Catalog.fields.name', 'rules' => 'required|max_length[191]'],
        'slug'              => ['label' => 'Catalog.fields.slug', 'rules' => 'required|max_length[191]|' . self::SLUG_RULE],
        'short_description' => ['label' => 'Catalog.fields.short_description', 'rules' => 'permit_empty|max_length[65535]'],
        'description'       => ['label' => 'Catalog.fields.description', 'rules' => 'permit_empty|max_length[16777215]'],
        'specs'             => ['label' => 'Catalog.fields.specs', 'rules' => 'permit_empty|max_length[65535]'],
        'meta_title'        => ['label' => 'Catalog.fields.meta_title', 'rules' => 'permit_empty|max_length[191]'],
        'meta_description'  => ['label' => 'Catalog.fields.meta_description', 'rules' => 'permit_empty|max_length[255]'],
        'safety_info'       => ['label' => 'Catalog.fields.safety_info', 'rules' => 'permit_empty|max_length[65535]'],
        'care_instructions' => ['label' => 'Catalog.fields.care_instructions', 'rules' => 'permit_empty|max_length[65535]'],
        'badge'             => ['label' => 'Catalog.fields.badge', 'rules' => 'permit_empty|max_length[30]'],
    ];
    protected $validationMessages = [
        'slug' => ['regex_match' => 'Catalog.validation.slug'],
    ];

    #[Override]
    protected function initialize(): void
    {
        parent::initialize();
        $this->initAuditable('product', 'product_id', 'locale');
        $this->initChangeEvents('catalog.productChanged', 'product_id');
    }
}
