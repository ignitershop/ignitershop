<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use IgniterShop\Shop\Config\Home;
use IgniterShop\Shop\Contracts\InstagramFeedInterface;
use IgniterShop\Shop\ViewModels\InstagramPost;
use Throwable;

/**
 * The latest Instagram posts from the feed set in IgniterShop\Shop\Config\Home
 * (Settings › Home page › Instagram), for any page that shows them. A
 * failing feed is logged and gives no posts, never an error page.
 *
 * @internal
 */
final readonly class InstagramPosts
{
    public function __construct(private Home $config)
    {
    }

    /**
     * The profile URL, or null when the shop has none.
     */
    public function profileUrl(): ?string
    {
        $url = trim((string) setting('Home.instagramUrl'));

        return $url === '' ? null : $url;
    }

    /**
     * `@name` from the profile URL, for a section title.
     */
    public function handle(): string
    {
        $url = $this->profileUrl();

        if ($url === null) {
            return '';
        }

        $name = explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'))[0];

        return $name === '' ? '' : '@' . $name;
    }

    /**
     * How many tiles a page shows.
     */
    public function count(): int
    {
        return max(0, $this->config->instagramCount);
    }

    /**
     * @return list<InstagramPost>
     */
    public function latest(): array
    {
        if ($this->profileUrl() === null) {
            return [];
        }

        $class = $this->config->instagramFeed;

        try {
            $feed = new $class($this->config);

            return $feed instanceof InstagramFeedInterface ? $feed->posts($this->count()) : [];
        } catch (Throwable $e) {
            log_message('error', 'Instagram feed failed: {message}', ['message' => $e->getMessage()]);

            return [];
        }
    }
}
