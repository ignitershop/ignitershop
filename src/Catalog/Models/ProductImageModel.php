<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Catalog\Entities\ProductImage;
use Override;

/**
 * Write images through ProductImageService, which owns the files.
 */
class ProductImageModel extends Model
{
    use Auditable;
    use SignalsChanges;

    protected $table           = 'product_images';
    protected $primaryKey      = 'id';
    protected $returnType      = ProductImage::class;
    protected $useTimestamps   = true;
    protected $allowedFields   = ['product_id', 'variant_id', 'path', 'alt', 'kind', 'width', 'height', 'has_webp', 'position'];
    protected $validationRules = [
        'id'         => 'permit_empty|is_natural_no_zero',
        'product_id' => 'required|is_natural_no_zero|is_not_unique[products.id]',
        'variant_id' => 'permit_empty|is_natural_no_zero|is_not_unique[product_variants.id]',
        // A path relative to the image storage, never a URL or a way up.
        'path'     => ['label' => 'Catalog.fields.path', 'rules' => 'required|max_length[255]|regex_match[/^(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9\/._-]*$/]'],
        'alt'      => ['label' => 'Catalog.fields.alt', 'rules' => 'permit_empty|max_length[255]'],
        'kind'     => 'permit_empty|in_list[photo,render,ai]',
        'width'    => 'permit_empty|is_natural',
        'height'   => 'permit_empty|is_natural',
        'has_webp' => 'permit_empty|in_list[0,1]',
        'position' => 'permit_empty|integer',
    ];
    protected $validationMessages = [
        'path' => ['regex_match' => 'Catalog.validation.path'],
    ];

    /**
     * Images of the given products in display order.
     *
     * @param list<int> $productIds
     *
     * @return list<ProductImage>
     */
    public function ofProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->whereIn('product_id', $productIds)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    #[Override]
    protected function initialize(): void
    {
        $this->initAuditable('product', 'product_id');
        $this->initChangeEvents('catalog.productChanged', 'product_id');
    }
}
