<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Drivers;

use IgniterShop\Inquiries\Contracts\InquiryTypeInterface;
use IgniterShop\Inquiries\Data\InquiryDetail;
use IgniterShop\Inquiries\Data\InquiryProduct;
use IgniterShop\Inquiries\Entities\Inquiry;
use Override;

/**
 * The defaults of a request type: no product needed, no own texts, the
 * input stored as validated, nothing personalised. A type extends it and
 * overrides what differs.
 */
abstract class BaseInquiryType implements InquiryTypeInterface
{
    /**
     * Uses the type's wording `<textPrefix>.<key>` when that key exists,
     * else the shared `Inquiries.<key>`.
     *
     * @param array<int|string, mixed> $args
     */
    #[Override]
    public function text(string $key, array $args = [], ?string $locale = null): string
    {
        $prefix = $this->textPrefix();

        if ($prefix !== null) {
            $text = lang($prefix . '.' . $key, $args, $locale);

            if (is_string($text) && $text !== $prefix . '.' . $key) {
                return $text;
            }
        }

        return (string) lang('Inquiries.' . $key, $args, $locale);
    }

    #[Override]
    public function badge(): string
    {
        return 'bg-secondary-lt';
    }

    #[Override]
    public function product(int $productId, string $locale): ?InquiryProduct
    {
        return null;
    }

    #[Override]
    public function requiresProduct(): bool
    {
        return false;
    }

    /**
     * @param array<string, string> $input
     *
     * @return array<string, string>
     */
    #[Override]
    public function prepare(array $input): array
    {
        return $input;
    }

    /**
     * The type's own fields, as validated.
     *
     * @param array<string, string> $input
     *
     * @return array<string, bool|float|int|string|null>
     */
    #[Override]
    public function details(array $input, ?InquiryProduct $product): array
    {
        return array_intersect_key($input, array_flip($this->fields()));
    }

    #[Override]
    public function keepsVariant(): bool
    {
        return false;
    }

    /**
     * The first row's value on one line, shortened.
     */
    #[Override]
    public function summary(Inquiry $inquiry, int $length = 60): string
    {
        $first = $this->detailRows($inquiry)[0] ?? null;

        if (! $first instanceof InquiryDetail) {
            return '';
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $first->value));

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
    }

    #[Override]
    public function lineLabel(Inquiry $inquiry, ?string $locale = null): string
    {
        return $this->label($locale);
    }

    #[Override]
    public function personalization(Inquiry $inquiry, ?string $locale = null): ?string
    {
        return null;
    }

    /**
     * The language key prefix of the texts in which this type differs from
     * the shared `Inquiries.*` ones (`Acme`, for `Acme.quote.intro`), or null.
     */
    protected function textPrefix(): ?string
    {
        return null;
    }
}
