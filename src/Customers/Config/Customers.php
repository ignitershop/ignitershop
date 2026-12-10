<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Customers\Contracts\BusinessIdFormatInterface;
use IgniterShop\Customers\Contracts\CustomerListColumnsInterface;

class Customers extends BaseConfig
{
    /**
     * Customers per page in the admin list.
     */
    public int $perPage = 25;

    /**
     * Columns other domains add to the admin list: classes implementing
     * CustomerListColumnsInterface, each a class name or
     * `['class' => Name::class, 'order' => 10]`. Domains append theirs
     * from their Registrar.
     *
     * @var list<array{class: class-string<CustomerListColumnsInterface>, order?: int}|class-string<CustomerListColumnsInterface>>
     */
    public array $listColumns = [];

    /**
     * The format of the business identifiers (company, tax and VAT id) by
     * country: ISO 3166-1 alpha-2 code => class. A country that is not
     * listed gets GenericBusinessIdFormat. Country packs add theirs from
     * their Registrar.
     *
     * @var array<string, class-string<BusinessIdFormatInterface>>
     */
    public array $businessIdFormats = [];

    /**
     * Postal code formats by country: ISO 3166-1 alpha-2 code => regular
     * expression for the whole value, written so that it works in PHP and
     * in the browser (no delimiters, no anchors), e.g. '\d{5}'. The browser
     * compiles it with the `v` flag: escape a literal `-` inside a
     * character class ('[A-Z0-9 \-]'). A country
     * that is not listed gets a loose check
     * (CustomerRules::ZIP_FALLBACK_PATTERN).
     *
     * @var array<string, string>
     */
    public array $postalCodePatterns = [];
}
