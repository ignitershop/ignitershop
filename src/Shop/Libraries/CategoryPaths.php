<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * The path of a category in the storefront URL: the slugs of the visible
 * categories from the top down to it, `home/kitchen/pans`. Built from the
 * category tree and the slugs read once per locale, so a whole menu costs
 * one query, not one per category.
 *
 * A locale builds its path from its own slugs; where a category has no
 * slug in that locale, the default locale's slug stands in for it, as it
 * does for the texts.
 *
 * @internal
 */
final class CategoryPaths
{
    /**
     * Slugs per locale asked for: locale => category id => slug.
     *
     * @var array<string, array<int, string>>
     */
    private array $slugs = [];

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(private readonly VisibleCategoryTree $categories, private readonly string $defaultLocale, ?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * The path of a visible category in a locale, or null when it is not
     * visible or one of the categories on the way has no slug at all.
     */
    public function path(int $categoryId, string $locale): ?string
    {
        $slugs    = $this->slugsIn($locale);
        $segments = [];

        foreach ($this->categories->trailIds($categoryId) as $id) {
            if (! isset($slugs[$id])) {
                return null;
            }

            $segments[] = $slugs[$id];
        }

        return $segments === [] ? null : implode('/', $segments);
    }

    /**
     * The path in every locale the category has a slug of its own in.
     *
     * @param array<string, string> $ownSlugs locale => slug of the category itself
     *
     * @return array<string, string> locale => path
     */
    public function pathsIn(int $categoryId, array $ownSlugs): array
    {
        $paths = [];

        foreach (array_keys($ownSlugs) as $locale) {
            $path = $this->path($categoryId, $locale);

            if ($path !== null) {
                $paths[$locale] = $path;
            }
        }

        return $paths;
    }

    /**
     * @return array<int, string> category id => slug in the locale, else in the default locale
     */
    private function slugsIn(string $locale): array
    {
        if (isset($this->slugs[$locale])) {
            return $this->slugs[$locale];
        }

        $rows = $this->db->table('category_translations')
            ->select('category_id, locale, slug')
            ->whereIn('locale', array_values(array_unique([$locale, $this->defaultLocale])))
            ->get()
            ->getResultArray();
        $slugs = [];

        foreach ($rows as $row) {
            $id = (int) $row['category_id'];

            if ($row['locale'] === $locale || ! isset($slugs[$id])) {
                $slugs[$id] = (string) $row['slug'];
            }
        }

        return $this->slugs[$locale] = $slugs;
    }
}
