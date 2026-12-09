<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;

class PaymentMethodTranslationModel extends Model
{
    use Auditable;

    protected $table           = 'payment_method_translations';
    protected $primaryKey      = 'id';
    protected $returnType      = 'object';
    protected $useTimestamps   = false;
    protected $allowedFields   = ['payment_method_id', 'locale', 'name', 'description'];
    protected $validationRules = [
        'payment_method_id' => 'required|is_natural_no_zero',
        'locale'            => 'required|alpha_dash|max_length[5]',
        'name'              => 'required|string|max_length[100]',
        'description'       => 'permit_empty|string',
    ];

    protected function initialize(): void
    {
        $this->initAuditable('payment_method', 'payment_method_id', 'locale');
    }
}
