<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;
use IgniterShop\Catalog\Enums\ProductStatus;
use Michalsn\CodeIgniterTranslatable\Traits\TranslatableEntity;

/**
 * A product as presented: name, texts and categories. What a customer
 * actually buys is one of its variants.
 *
 * @property int                   $id
 * @property bool                  $is_made_to_measure no right of withdrawal
 * @property int                   $position
 * @property string                $status
 * @property int                   $tax_class_id
 * @property array<string, object> $translations       name, slug, … per locale
 */
class Product extends Entity
{
    use TranslatableEntity;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'                 => '?int',
        'tax_class_id'       => 'int',
        'status'             => 'string',
        'is_made_to_measure' => 'bool',
        'position'           => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    public function getStatusEnum(): ProductStatus
    {
        return ProductStatus::from($this->status);
    }

    public function isActive(): bool
    {
        return $this->status === ProductStatus::Active->value;
    }
}
