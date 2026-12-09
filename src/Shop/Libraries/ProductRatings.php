<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Shop\Config\Shop as ShopConfig;
use IgniterShop\Shop\Contracts\ProductRatingProviderInterface;
use IgniterShop\Shop\ViewModels\ProductRating;
use Throwable;

/**
 * Asks the registered rating provider (Shop::$ratingProviders; the first
 * valid one wins). Without a provider, or when it fails, the storefront
 * shows no ratings: a broken provider never takes a page down.
 *
 * @internal
 */
final class ProductRatings
{
    private ?ProductRatingProviderInterface $provider = null;
    private bool $resolved                            = false;

    /**
     * @param list<int> $productIds
     *
     * @return array<int, ProductRating>
     */
    public function ratings(array $productIds): array
    {
        $provider = $this->provider();

        if (! $provider instanceof ProductRatingProviderInterface || $productIds === []) {
            return [];
        }

        try {
            return $provider->ratings($productIds);
        } catch (Throwable $e) {
            log_message('error', 'Product ratings failed: {error}', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function jsonLdReviews(int $productId, int $limit): array
    {
        $provider = $this->provider();

        if (! $provider instanceof ProductRatingProviderInterface || $limit < 1) {
            return [];
        }

        try {
            return $provider->jsonLdReviews($productId, $limit);
        } catch (Throwable $e) {
            log_message('error', 'Product reviews for JSON-LD failed: {error}', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private function provider(): ?ProductRatingProviderInterface
    {
        if (! $this->resolved) {
            $this->resolved = true;

            foreach (config(ShopConfig::class)->ratingProviders as $class) {
                if (is_a($class, ProductRatingProviderInterface::class, true)) {
                    $this->provider = new $class();

                    break;
                }
            }
        }

        return $this->provider;
    }
}
