<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Catalog\Entities\ProductVariant;
use Override;

/**
 * Every insert or update that carries price_gross writes a price_history
 * row when the price differs from the last one recorded (Omnibus). It is a
 * model event, so no code path can change a price without leaving a trace.
 *
 * stock_on_hand is not an allowed field: stock changes only through
 * IgniterShop\Catalog\Services\StockService, which records every movement.
 */
class ProductVariantModel extends Model
{
    use Auditable;
    use SignalsChanges;

    protected $table          = 'product_variants';
    protected $primaryKey     = 'id';
    protected $returnType     = ProductVariant::class;
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'product_id',
        'sku',
        'gtin',
        'price_gross',
        'compare_at_price_gross',
        'track_stock',
        'allow_backorder',
        'availability',
        'lead_time_days',
        'weight_g',
        'is_default',
        'position',
    ];
    protected $validationRules = [
        'id'                     => 'permit_empty|is_natural_no_zero',
        'product_id'             => 'required|is_natural_no_zero',
        'sku'                    => ['label' => 'Catalog.fields.sku', 'rules' => 'required|max_length[64]|regex_match[/^[A-Za-z0-9._-]+$/]|is_unique[product_variants.sku,id,{id}]'],
        'gtin'                   => ['label' => 'Catalog.fields.gtin', 'rules' => 'permit_empty|gtin'],
        'price_gross'            => ['label' => 'Catalog.fields.price_gross', 'rules' => 'required|is_natural|less_than_equal_to[4294967295]'],
        'compare_at_price_gross' => ['label' => 'Catalog.fields.compare_at_price_gross', 'rules' => 'permit_empty|is_natural|less_than_equal_to[4294967295]'],
        'track_stock'            => 'permit_empty|in_list[0,1]',
        'allow_backorder'        => 'permit_empty|in_list[0,1]',
        'availability'           => 'permit_empty|in_list[in_stock,made_to_order,personalized]',
        'lead_time_days'         => ['label' => 'Catalog.fields.lead_time_days', 'rules' => 'permit_empty|is_natural|less_than_equal_to[65535]'],
        'weight_g'               => ['label' => 'Catalog.fields.weight_g', 'rules' => 'permit_empty|is_natural'],
        'is_default'             => 'permit_empty|in_list[0,1]',
        'position'               => 'permit_empty|integer',
    ];
    protected $validationMessages = [
        'sku' => [
            'regex_match' => 'Catalog.validation.sku',
            'is_unique'   => 'Catalog.validation.skuTaken',
        ],
    ];
    protected $afterInsert = ['recordPriceAfterInsert'];
    protected $afterUpdate = ['recordPriceAfterUpdate'];

    /**
     * The default variant of a product.
     */
    public function defaultFor(int $productId): ?ProductVariant
    {
        /** @var ProductVariant|null $variant */
        $variant = $this->where('product_id', $productId)->where('is_default', 1)->first();

        return $variant;
    }

    #[Override]
    protected function initialize(): void
    {
        $this->initAuditable('product_variant');
        $this->initChangeEvents('catalog.productChanged', 'product_id');
    }

    /**
     * @param array{id: int|string, data: array<string, mixed>, result: bool} $eventData
     *
     * @return array{id: int|string, data: array<string, mixed>, result: bool}
     */
    protected function recordPriceAfterInsert(array $eventData): array
    {
        if ($eventData['result'] && array_key_exists('price_gross', $eventData['data'])) {
            $this->recordPrice((int) $eventData['id'], (int) $eventData['data']['price_gross']);
        }

        return $eventData;
    }

    /**
     * An update without ids (a bare where()->update()) has nothing to
     * attribute the price to, so it must not carry price_gross; use
     * update($id, …) for prices.
     *
     * @param array{id: list<int|string>|null, data: array<string, mixed>, result: bool} $eventData
     *
     * @return array{id: list<int|string>|null, data: array<string, mixed>, result: bool}
     */
    protected function recordPriceAfterUpdate(array $eventData): array
    {
        if ($eventData['result'] && array_key_exists('price_gross', $eventData['data'])) {
            foreach ($eventData['id'] ?? [] as $id) {
                $this->recordPrice((int) $id, (int) $eventData['data']['price_gross']);
            }
        }

        return $eventData;
    }

    private function recordPrice(int $variantId, int $priceGross): void
    {
        model(PriceHistoryModel::class)->record($variantId, $priceGross, Time::now());
    }
}
