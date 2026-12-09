<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Inquiries;

use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Inquiries\Data\InquiryDetail;
use IgniterShop\Inquiries\Data\InquiryProduct;
use IgniterShop\Inquiries\Drivers\BaseInquiryType;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Libraries\InquiryProducts;
use Override;

/**
 * A request type for tests, since the platform registers none: a custom
 * piece in the size the customer types, for a product flagged made to the
 * customer's specification (`products.is_made_to_measure`) or as a general
 * request without one (then the note describes it). Its texts are the
 * shared `Inquiries.*` ones.
 *
 * Registered by InquiryFixtures for every test that uses it.
 *
 * Details: `size` (text).
 */
class SampleInquiryType extends BaseInquiryType
{
    public const string KEY = 'sample';

    /**
     * The type's name. Not a language key, so lang() shows it as it is.
     */
    public const string LABEL = 'Sample request';

    /**
     * The label of the size row. Not a language key either.
     */
    public const string SIZE_LABEL = 'Size';

    #[Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[Override]
    public function label(?string $locale = null): string
    {
        return self::LABEL;
    }

    #[Override]
    public function product(int $productId, string $locale): ?InquiryProduct
    {
        $product = $productId > 0 ? model(ProductModel::class, false)->find($productId) : null;

        if (! $product instanceof Product || ! $product->is_made_to_measure) {
            return null;
        }

        return (new InquiryProducts())->find($productId, $locale);
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function fields(): array
    {
        return ['size'];
    }

    /**
     * Without a product the note is the description, so it is required.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    #[Override]
    public function rules(?InquiryProduct $product): array
    {
        return [
            'size' => ['label' => self::SIZE_LABEL, 'rules' => 'required|max_length[100]'],
            'note' => ['label' => 'Inquiries.fields.note', 'rules' => ($product instanceof InquiryProduct ? 'permit_empty' : 'required|min_length[10]') . '|max_length[5000]'],
        ];
    }

    /**
     * @return list<InquiryDetail>
     */
    #[Override]
    public function detailRows(Inquiry $inquiry, ?string $locale = null): array
    {
        $size = $this->size($inquiry);

        return $size === '' ? [] : [new InquiryDetail('size', self::SIZE_LABEL, $size)];
    }

    /**
     * The size, as the line description starts.
     */
    #[Override]
    public function lineLabel(Inquiry $inquiry, ?string $locale = null): string
    {
        $size = $this->size($inquiry);

        return $size === '' ? $this->label($locale) : $size;
    }

    private function size(Inquiry $inquiry): string
    {
        $size = $inquiry->detail('size');

        return is_string($size) ? $size : '';
    }
}
