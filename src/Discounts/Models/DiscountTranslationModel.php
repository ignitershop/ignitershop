<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;

class DiscountTranslationModel extends Model
{
    use Auditable;

    protected $table           = 'discount_translations';
    protected $primaryKey      = 'id';
    protected $returnType      = 'object';
    protected $useTimestamps   = false;
    protected $allowedFields   = ['discount_id', 'locale', 'name'];
    protected $validationRules = [
        'discount_id' => 'required|is_natural_no_zero',
        'locale'      => 'required|alpha_dash|max_length[5]',
        'name'        => 'required|string|max_length[100]',
    ];

    protected function initialize(): void
    {
        $this->initAuditable('discount', 'discount_id', 'locale');
    }
}
