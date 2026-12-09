<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Contracts;

use IgniterShop\Inquiries\Data\InquiryDetail;
use IgniterShop\Inquiries\Data\InquiryProduct;
use IgniterShop\Inquiries\Entities\Inquiry;

/**
 * One kind of customer request (a product in the customer's dimensions,
 * a gift wrap, …), registered by a package. Every type goes through the
 * same life: numbering, the seller's quote, the signed quote link,
 * accepting into the cart, expiry, e-mails and audit. A type only decides
 * what the customer fills in, what is stored in `inquiries.details` and
 * how it is shown.
 *
 * Registered in `Inquiries\Config\Inquiries::$types` (a list of class names;
 * an add-on appends its own from its Registrar) and resolved by
 * `service('inquiryTypes')`. Extend `Inquiries\Drivers\BaseInquiryType`
 * rather than implementing every method.
 */
interface InquiryTypeInterface
{
    /**
     * Stored in `inquiries.type`: lower case letters, digits and
     * underscores, at most 20 characters. Never change it once requests of
     * the type exist.
     */
    public function key(): string;

    /**
     * The name shown in the admin and in e-mails.
     */
    public function label(?string $locale = null): string;

    /**
     * Tabler badge class of the type in the admin (`bg-azure-lt`).
     */
    public function badge(): string;

    /**
     * A text that may differ by type: the type's own wording of the shared
     * `Inquiries.<key>` text (the quote notice, the e-mail subjects, …),
     * else the shared text.
     *
     * @param array<int|string, mixed> $args
     */
    public function text(string $key, array $args = [], ?string $locale = null): string;

    /**
     * The product a request of this type may be for, or null when it is not
     * one (not active, or not offered with this kind of request).
     */
    public function product(int $productId, string $locale): ?InquiryProduct;

    /**
     * Whether a request of this type must name a product.
     */
    public function requiresProduct(): bool;

    /**
     * The form fields of this type, besides the shared ones
     * (`InquiryRequests::FIELDS`).
     *
     * @return list<string>
     */
    public function fields(): array;

    /**
     * Normalises the trimmed input (shared and own fields) before it is
     * validated, e.g. one kind of line break.
     *
     * @param array<string, string> $input
     *
     * @return array<string, string>
     */
    public function prepare(array $input): array;

    /**
     * Validation rules of the type's own fields, and of the shared ones it
     * handles differently (a higher quantity, a required note). They
     * replace the shared rules of the same field.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    public function rules(?InquiryProduct $product): array;

    /**
     * What the request stores in `inquiries.details`, from the validated
     * input.
     *
     * @param array<string, string> $input
     *
     * @return array<string, bool|float|int|string|null>
     */
    public function details(array $input, ?InquiryProduct $product): array;

    /**
     * Whether the request keeps the chosen variant (or the only one), so the
     * seller's first quote starts from its price and lead time.
     */
    public function keepsVariant(): bool;

    /**
     * What the customer asked for beyond the product, variant, quantity and
     * note, in the order shown in the admin, in e-mails and on the
     * customer's pages.
     *
     * @return list<InquiryDetail>
     */
    public function detailRows(Inquiry $inquiry, ?string $locale = null): array;

    /**
     * What the request is about in one line, for the admin list.
     */
    public function summary(Inquiry $inquiry, int $length = 60): string;

    /**
     * The start of the cart and order line description (the dimensions,
     * "gift-wrapped"); the variant and the quote number follow.
     */
    public function lineLabel(Inquiry $inquiry, ?string $locale = null): string;

    /**
     * What the order line is personalised with, verbatim
     * (`CartLine::$personalization`, `order_items.personalization`), or null.
     */
    public function personalization(Inquiry $inquiry, ?string $locale = null): ?string;
}
