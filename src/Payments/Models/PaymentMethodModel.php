<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Payments\Entities\PaymentMethod;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;

class PaymentMethodModel extends Model
{
    use Auditable;
    use HasTranslations;

    protected $table         = 'payment_methods';
    protected $primaryKey    = 'id';
    protected $returnType    = PaymentMethod::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'code',
        'driver',
        'fee_gross',
        'allowed_shipping_codes',
        'config',
        'is_active',
        'position',
    ];

    /**
     * `driver` is a code of Config\Payments::$drivers, never a class name.
     */
    protected $validationRules = [
        'id'                     => 'permit_empty|is_natural_no_zero',
        'code'                   => 'required|alpha_dash|max_length[50]|is_unique[payment_methods.code,id,{id}]',
        'driver'                 => 'required|max_length[50]|regex_match[/^[a-z0-9_-]+$/]',
        'fee_gross'              => 'required|is_natural',
        'allowed_shipping_codes' => 'permit_empty|valid_json',
        'config'                 => 'permit_empty|valid_json',
        'is_active'              => 'permit_empty|in_list[0,1]',
        'position'               => 'permit_empty|is_natural',
    ];

    /**
     * Active methods in display order, translated to the current locale
     * with a fallback to the default one.
     *
     * @return list<PaymentMethod>
     */
    public function findActive(): array
    {
        return $this->useFallbackLocale()
            ->where('is_active', 1)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * Every method, active or not, with all translations, for the admin.
     *
     * @return list<PaymentMethod>
     */
    public function findAllForAdmin(): array
    {
        return $this->withAllTranslations()
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    public function findActiveByCode(string $code): ?PaymentMethod
    {
        return $this->useFallbackLocale()
            ->where('is_active', 1)
            ->where('code', $code)
            ->first();
    }

    /**
     * A method by code, active or not: a gateway notification or refund
     * for an order may arrive after its method was switched off.
     */
    public function findByCode(string $code): ?PaymentMethod
    {
        return $this->useFallbackLocale()
            ->where('code', $code)
            ->first();
    }

    protected function initialize(): void
    {
        $this->initTranslations(PaymentMethodTranslationModel::class);
        $this->initAuditable('payment_method');
    }
}
