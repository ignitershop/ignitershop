<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Admin\Libraries\AdminBrand;
use IgniterShop\Core\Controllers\BaseController;

/**
 * The admin's colours as a stylesheet (see AdminBrand::css()).
 */
class ThemeController extends BaseController
{
    public function css(): ResponseInterface
    {
        // The URL carries the colour's version, so the browser may keep it
        return $this->response
            ->setContentType('text/css', 'UTF-8')
            ->setHeader('Cache-Control', 'private, max-age=31536000, immutable')
            ->setBody((new AdminBrand())->css());
    }
}
