<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Shop\Data\SlugMatch;

/**
 * Finds the record a storefront slug points to, in a translations table
 * (product_translations, category_translations), and its canonical slug.
 * Visibility is the caller's concern.
 *
 * @internal
 */
final readonly class SlugResolver
{
    /**
     * Former slugs per translations table (see TranslationWriter).
     */
    private const array REDIRECT_TABLES = [
        'product_translations'  => 'product_slug_redirects',
        'category_translations' => 'category_slug_redirects',
    ];

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private string $defaultLocale;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null, ?string $defaultLocale = null)
    {
        $this->db            = $db ?? Database::connect();
        $this->defaultLocale = $defaultLocale ?? config('App')->defaultLocale;
    }

    /**
     * Finds a slug in the requested locale, then in the default locale for
     * a link made before the page was translated (or shared from the other
     * language). In the second case the canonical slug is the requested
     * locale's own slug when there is one. A slug no record uses any more
     * may be a former one (resolveFormerSlug()); live slugs always win.
     */
    public function resolve(string $table, string $ownerKey, string $slug, string $locale): ?SlugMatch
    {
        $ownerId = $this->ownerOfSlug($table, $ownerKey, $slug, $locale);

        if ($ownerId !== null) {
            return new SlugMatch($ownerId, $slug);
        }

        if ($locale === $this->defaultLocale) {
            return $this->resolveFormerSlug($table, $ownerKey, $slug, $locale);
        }

        $ownerId = $this->ownerOfSlug($table, $ownerKey, $slug, $this->defaultLocale);

        if ($ownerId === null) {
            return $this->resolveFormerSlug($table, $ownerKey, $slug, $locale);
        }

        $own = $this->db->table($table)
            ->select('slug')
            ->where($ownerKey, $ownerId)
            ->where('locale', $locale)
            ->get()
            ->getRowArray();

        return new SlugMatch($ownerId, $own === null ? $slug : (string) $own['slug']);
    }

    /**
     * The owner of a former slug (requested locale first, then the default
     * locale), with its current slug: old URLs redirect straight to the
     * live one, never through another former slug.
     */
    private function resolveFormerSlug(string $table, string $ownerKey, string $slug, string $locale): ?SlugMatch
    {
        $redirects = self::REDIRECT_TABLES[$table] ?? null;

        if ($redirects === null) {
            return null;
        }

        foreach (array_unique([$locale, $this->defaultLocale]) as $lookupLocale) {
            $ownerId = $this->ownerOfSlug($redirects, $ownerKey, $slug, $lookupLocale);

            if ($ownerId === null) {
                continue;
            }

            $current = $this->db->table($table)
                ->select('slug, locale')
                ->where($ownerKey, $ownerId)
                ->whereIn('locale', array_unique([$locale, $this->defaultLocale]))
                ->get()
                ->getResultArray();
            $slugs = array_column($current, 'slug', 'locale');
            $live  = $slugs[$locale] ?? $slugs[$this->defaultLocale] ?? null;

            return $live === null ? null : new SlugMatch($ownerId, (string) $live);
        }

        return null;
    }

    private function ownerOfSlug(string $table, string $ownerKey, string $slug, string $locale): ?int
    {
        $row = $this->db->table($table)
            ->select($ownerKey)
            ->where('locale', $locale)
            ->where('slug', $slug)
            ->get()
            ->getRowArray();

        return $row === null ? null : (int) $row[$ownerKey];
    }
}
