<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Contracts;

use IgniterShop\Shop\Config\Home;
use IgniterShop\Shop\ViewModels\InstagramPost;

/**
 * Posts for the Instagram section of the home page. The default
 * (ManualInstagramFeed) lists posts entered in Settings › Home page; an
 * installation can register a class reading the Instagram API instead
 * (Home::$instagramFeed). Implementations must not throw: on a failure
 * they return no posts and the section shows placeholders.
 */
interface InstagramFeedInterface
{
    public function __construct(Home $config);

    /**
     * @return list<InstagramPost> newest first, at most $limit
     */
    public function posts(int $limit): array;
}
