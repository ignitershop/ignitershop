<?php

declare(strict_types=1);

namespace IgniterShop\Settings\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Core\Contracts\BusinessIdExamplesInterface;

/**
 * The admin form of the seller details (Settings › Seller).
 */
class SellerForm extends BaseConfig
{
    /**
     * Where the placeholders of the business ids come from: a class
     * implementing BusinessIdExamplesInterface, created without arguments.
     * Customers registers its business id formats here; null shows the
     * form's generic placeholders.
     *
     * @var class-string<BusinessIdExamplesInterface>|null
     */
    public ?string $businessIdExamples = null;
}
