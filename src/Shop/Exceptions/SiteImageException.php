<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Exceptions;

use RuntimeException;

/**
 * An upload refused by IgniterShop\Shop\Services\SiteImages; the message
 * is translated and can be shown to the admin as it is.
 */
class SiteImageException extends RuntimeException
{
}
