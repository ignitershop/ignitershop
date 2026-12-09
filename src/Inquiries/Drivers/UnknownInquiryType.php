<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Drivers;

use IgniterShop\Inquiries\Data\InquiryDetail;
use IgniterShop\Inquiries\Data\InquiryProduct;
use IgniterShop\Inquiries\Entities\Inquiry;
use Override;

/**
 * Stands in for the type of a stored request whose type is no longer
 * registered (its add-on was removed): the request still opens, can be
 * quoted, declined and ordered, and shows its stored details as they are.
 * No new request of it can be sent.
 */
class UnknownInquiryType extends BaseInquiryType
{
    public function __construct(private readonly string $key)
    {
    }

    #[Override]
    public function key(): string
    {
        return $this->key;
    }

    #[Override]
    public function label(?string $locale = null): string
    {
        return lang('Inquiries.type.unknown', [$this->key], $locale);
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function fields(): array
    {
        return [];
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    #[Override]
    public function rules(?InquiryProduct $product): array
    {
        return [];
    }

    /**
     * Every stored detail, labelled with its key.
     *
     * @return list<InquiryDetail>
     */
    #[Override]
    public function detailRows(Inquiry $inquiry, ?string $locale = null): array
    {
        $rows = [];

        foreach ($inquiry->detailValues() as $key => $value) {
            $text = match (true) {
                $value === null   => '',
                is_bool($value)   => $value ? '1' : '0',
                is_scalar($value) => (string) $value,
                default           => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            };

            if ($text !== '') {
                $rows[] = new InquiryDetail((string) $key, (string) $key, $text);
            }
        }

        return $rows;
    }
}
