<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Config;

use CodeIgniter\Config\BaseService;
use IgniterShop\Inquiries\Libraries\InquiryTypeRegistry;

class Services extends BaseService
{
    /**
     * The registered request types (Config\Inquiries::$types).
     */
    public static function inquiryTypes(bool $getShared = true): InquiryTypeRegistry
    {
        if ($getShared) {
            return static::getSharedInstance('inquiryTypes');
        }

        return new InquiryTypeRegistry();
    }
}
