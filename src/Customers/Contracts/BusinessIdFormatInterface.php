<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Contracts;

use IgniterShop\Customers\Enums\BusinessIdType;

/**
 * The form the business identifiers take in one country.
 *
 * An implementation is registered for its country in
 * IgniterShop\Customers\Config\Customers::$businessIdFormats and is created
 * without arguments. It checks the form only (length, characters, prefix,
 * possibly a check digit): whether the identifier really exists is a
 * question for a register, not for a form.
 *
 * Values arrive trimmed; a VAT id arrives in upper case. Empty values never
 * reach a format: whether an identifier is required is the form's decision.
 */
interface BusinessIdFormatInterface
{
    /**
     * Whether the value is a well-formed identifier of this type.
     */
    public function isValid(BusinessIdType $type, string $value): bool;

    /**
     * The same check for the browser: the value of an HTML `pattern`
     * attribute (a JavaScript regular expression matching the whole value,
     * without anchors), or null when the browser should not check. It may
     * be more lenient than isValid(), which always has the last word, and
     * should accept lower case where the server turns the value to upper
     * case.
     */
    public function pattern(BusinessIdType $type): ?string;

    /**
     * An example shown as the placeholder of the field, '' for none.
     */
    public function example(BusinessIdType $type): string;

    /**
     * The message for a value that is not valid, in the current locale. It
     * should say what the identifier looks like.
     */
    public function message(BusinessIdType $type): string;
}
