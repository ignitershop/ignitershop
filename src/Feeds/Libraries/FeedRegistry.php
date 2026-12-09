<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Libraries;

use IgniterShop\Feeds\Config\Feeds;
use IgniterShop\Feeds\Contracts\FeedInterface;
use InvalidArgumentException;

/**
 * The feeds configured in IgniterShop\Feeds\Config\Feeds::$feeds.
 *
 * @internal
 */
final readonly class FeedRegistry
{
    /**
     * A feed id as it appears in the URL.
     */
    public const string ID_PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    private Feeds $config;

    public function __construct(?Feeds $config = null)
    {
        $this->config = $config ?? config(Feeds::class);
    }

    /**
     * Every configured feed id, enabled or not.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys($this->config->feeds)), self::isValidId(...)));
    }

    /**
     * @return list<string>
     */
    public function enabledIds(): array
    {
        return array_values(array_filter($this->ids(), $this->isEnabled(...)));
    }

    public function exists(string $id): bool
    {
        return in_array($id, $this->ids(), true);
    }

    public function isEnabled(string $id): bool
    {
        return $this->exists($id) && filter_var($this->config->feeds[$id]['enabled'] ?? false, FILTER_VALIDATE_BOOL);
    }

    /**
     * The token the feed URL needs, or '' when it is public.
     */
    public function token(string $id): string
    {
        return $this->exists($id) ? trim((string) ($this->config->feeds[$id]['token'] ?? '')) : '';
    }

    /**
     * Whether a request may read the feed: always without a token, else
     * only with the same token (compared in constant time).
     */
    public function allows(string $id, mixed $given): bool
    {
        $token = $this->token($id);

        return $token === '' || (is_string($given) && hash_equals($token, $given));
    }

    /**
     * @throws InvalidArgumentException for an unknown feed or a class that is no feed
     */
    public function driver(string $id): FeedInterface
    {
        if (! $this->exists($id)) {
            throw new InvalidArgumentException('Unknown feed "' . $id . '".');
        }

        $class = $this->config->feeds[$id]['class'];

        if (! is_a($class, FeedInterface::class, true)) {
            throw new InvalidArgumentException('Feed "' . $id . '": ' . $class . ' does not implement ' . FeedInterface::class . '.');
        }

        return new $class();
    }

    /**
     * Absolute URL of the feed, with its token.
     */
    public function url(string $id): string
    {
        $token = $this->token($id);

        // Not url_to(): reverse routing would keep the regex's escaped dot
        return site_url('feeds/' . $id . '.xml') . ($token === '' ? '' : '?' . http_build_query(['token' => $token]));
    }

    public static function isValidId(string $id): bool
    {
        return preg_match(self::ID_PATTERN, $id) === 1;
    }
}
