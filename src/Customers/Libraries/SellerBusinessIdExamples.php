<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Libraries;

use IgniterShop\Core\Contracts\BusinessIdExamplesInterface;

/**
 * The business id formats as placeholders of the seller form in Settings
 * (Config\SellerForm::$businessIdExamples).
 */
class SellerBusinessIdExamples implements BusinessIdExamplesInterface
{
    public function examples(?string $countryCode): array
    {
        $examples = (new BusinessIdFormats())->examples($countryCode);

        return [
            'company_id' => $examples['company_id'] ?? '',
            'tax_id'     => $examples['tax_id'] ?? '',
            'vat_id'     => $examples['vat_id'] ?? '',
        ];
    }
}
