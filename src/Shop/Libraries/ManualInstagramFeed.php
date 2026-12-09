<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Shop\Config\Home;
use IgniterShop\Shop\Contracts\InstagramFeedInterface;
use IgniterShop\Shop\Services\HomeSettings;
use IgniterShop\Shop\ViewModels\InstagramPost;

/**
 * The posts entered in Settings › Home page, one per line:
 * `image path under public/ | post URL`. Lines that are not exactly that
 * (a path outside public/, a link that is not https) are skipped.
 */
class ManualInstagramFeed implements InstagramFeedInterface
{
    public function __construct(private readonly Home $config)
    {
    }

    public function posts(int $limit): array
    {
        $raw   = setting('Home.instagramPosts');
        $posts = [];

        foreach (HomeSettings::parsePosts(is_string($raw) ? $raw : $this->config->instagramPosts) as $post) {
            if (count($posts) >= $limit) {
                break;
            }

            $posts[] = new InstagramPost(base_url($post['image']), $post['url']);
        }

        return $posts;
    }
}
