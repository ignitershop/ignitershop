<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Data;

/**
 * One line of what the customer asked for, as a request type shows it
 * (InquiryTypeInterface::detailRows()).
 */
final readonly class InquiryDetail
{
    /**
     * @param string      $key       the field it comes from, for markup hooks (`data-inquiry-detail`)
     * @param string      $label     translated
     * @param string      $value     plain text, line breaks kept
     * @param bool        $prominent shown large on the admin detail (a text to print)
     * @param string|null $hint      a note under a prominent value in the admin (its length)
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $value,
        public bool $prominent = false,
        public ?string $hint = null,
    ) {
    }
}
