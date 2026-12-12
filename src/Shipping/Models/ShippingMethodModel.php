<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Shipping\Entities\ShippingMethod;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;

class ShippingMethodModel extends Model
{
    use Auditable;
    use HasTranslations;

    protected $table         = 'shipping_methods';
    protected $primaryKey    = 'id';
    protected $returnType    = ShippingMethod::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'code',
        'driver',
        'price_gross',
        'free_from_gross',
        'min_order_gross',
        'max_order_gross',
        'max_weight_g',
        'countries',
        'config',
        'is_active',
        'position',
    ];

    /**
     * `driver` is a code of Config\Shipping::$drivers, never a class name.
     */
    protected $validationRules = [
        'id'              => 'permit_empty|is_natural_no_zero',
        'code'            => 'required|alpha_dash|max_length[50]|is_unique[shipping_methods.code,id,{id}]',
        'driver'          => 'required|max_length[50]|regex_match[/^[a-z0-9_-]+$/]',
        'price_gross'     => 'required|is_natural',
        'free_from_gross' => 'permit_empty|is_natural',
        'min_order_gross' => 'permit_empty|is_natural',
        'max_order_gross' => 'permit_empty|is_natural',
        'max_weight_g'    => 'permit_empty|is_natural',
        'countries'       => 'permit_empty|valid_json',
        'config'          => 'permit_empty|valid_json',
        'is_active'       => 'permit_empty|in_list[0,1]',
        'position'        => 'permit_empty|is_natural',
    ];

    /**
     * Active methods in display order, translated to the current locale
     * with a fallback to the default one.
     *
     * @return list<ShippingMethod>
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
     * Active methods in display order, without their names, for callers
     * that only need the prices and limits.
     *
     * @return list<ShippingMethod>
     */
    public function findActiveWithoutTranslations(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * Every method, active or not, with all translations, for the admin.
     *
     * @return list<ShippingMethod>
     */
    public function findAllForAdmin(): array
    {
        return $this->withAllTranslations()
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    public function findActiveByCode(string $code): ?ShippingMethod
    {
        return $this->useFallbackLocale()
            ->where('is_active', 1)
            ->where('code', $code)
            ->first();
    }

    protected function initialize(): void
    {
        $this->initTranslations(ShippingMethodTranslationModel::class);
        $this->initAuditable('shipping_method');
    }
}
