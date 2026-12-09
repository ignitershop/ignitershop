<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Data;

/**
 * A variant of the product a request is for: what the request forms and
 * request types need of it.
 */
final readonly class InquiryVariant
{
    /**
     * @param int      $priceGross   the shop price, cents incl. VAT
     * @param int|null $leadTimeDays working days to make it, when it is made to order
     * @param bool     $personalized sold only with the customer's own text
     */
    public function __construct(
        public int $id,
        public string $label,
        public int $priceGross,
        public ?int $leadTimeDays = null,
        public bool $personalized = false,
    ) {
    }
}
