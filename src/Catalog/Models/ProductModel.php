<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Enums\ProductStatus;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;
use Override;

/**
 * Create products through ProductService, which also creates the default
 * variant and the slugs. This model is for reading and plain updates.
 */
class ProductModel extends Model
{
    use Auditable;
    use HasTranslations;
    use SignalsChanges;

    protected $table          = 'products';
    protected $primaryKey     = 'id';
    protected $returnType     = Product::class;
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'tax_class_id',
        'status',
        'is_made_to_measure',
        'position',
    ];
    protected $validationRules = [
        'id'                 => 'permit_empty|is_natural_no_zero',
        'tax_class_id'       => ['label' => 'Catalog.fields.tax_class', 'rules' => 'required|is_natural_no_zero|is_not_unique[tax_classes.id]'],
        'status'             => ['label' => 'Catalog.fields.status', 'rules' => 'required|in_list[draft,active,archived]'],
        'is_made_to_measure' => ['label' => 'Catalog.fields.is_made_to_measure', 'rules' => 'permit_empty|in_list[0,1]'],
        'position'           => ['label' => 'Catalog.fields.position', 'rules' => 'permit_empty|integer'],
    ];

    /**
     * Active products only.
     */
    public function active(): static
    {
        $this->where($this->table . '.status', ProductStatus::Active->value);

        return $this;
    }

    #[Override]
    protected function initialize(): void
    {
        $this->initTranslations(ProductTranslationModel::class);
        $this->initAuditable('product');
        $this->initChangeEvents('catalog.productChanged');
    }
}
