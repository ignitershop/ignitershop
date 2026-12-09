<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Reads the catalog's translation tables (product_translations,
 * category_translations, option_translations, …) for the storefront:
 * texts in the requested locale, falling back to the default locale
 * where a translation is missing.
 *
 * @internal
 */
final readonly class CatalogTexts
{
    public string $defaultLocale;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null, ?string $defaultLocale = null)
    {
        $this->db            = $db ?? Database::connect();
        $this->defaultLocale = $defaultLocale ?? config('App')->defaultLocale;
    }

    /**
     * Translation rows per owner id: the requested locale, or the default
     * locale where the requested one is missing.
     *
     * @param list<int> $ownerIds
     *
     * @return array<int, array<string, mixed>>
     */
    public function translations(string $table, string $ownerKey, array $ownerIds, string $locale): array
    {
        if ($ownerIds === []) {
            return [];
        }

        $rows = $this->db->table($table)
            ->whereIn($ownerKey, $ownerIds)
            ->whereIn('locale', array_values(array_unique([$locale, $this->defaultLocale])))
            ->get()
            ->getResultArray();

        $byOwner = [];

        foreach ($rows as $row) {
            $ownerId = (int) $row[$ownerKey];

            if ($row['locale'] === $locale || ! isset($byOwner[$ownerId])) {
                $byOwner[$ownerId] = $row;
            }
        }

        return $byOwner;
    }

    /**
     * Slug and last change of each translation, per owner and locale.
     *
     * @param list<int> $ownerIds
     *
     * @return array<int, array<string, array{slug: string, updatedAt: string|null}>>
     */
    public function slugsOf(string $table, string $ownerKey, array $ownerIds): array
    {
        $rows = $this->db->table($table)
            ->select($ownerKey . ', locale, slug, updated_at')
            ->whereIn($ownerKey, $ownerIds)
            ->get()
            ->getResultArray();

        $byOwner = [];

        foreach ($rows as $row) {
            $byOwner[(int) $row[$ownerKey]][(string) $row['locale']] = [
                'slug'      => (string) $row['slug'],
                'updatedAt' => $row['updated_at'] === null ? null : (string) $row['updated_at'],
            ];
        }

        return $byOwner;
    }

    /**
     * One owner's slug in each locale that has a translation.
     *
     * @return array<string, string> locale => slug
     */
    public function slugs(string $table, string $ownerKey, int $ownerId): array
    {
        return array_map(static fn (array $entry): string => $entry['slug'], $this->slugsOf($table, $ownerKey, [$ownerId])[$ownerId] ?? []);
    }

    /**
     * A product text, or the default locale's when this locale leaves it
     * empty: safety information must not disappear in a translation.
     *
     * @param array<string, mixed> $text the translation row in use
     */
    public function productTextWithFallback(int $productId, array $text, string $field): string
    {
        $value = trim((string) ($text[$field] ?? ''));

        if ($value !== '' || ($text['locale'] ?? null) === $this->defaultLocale) {
            return $value;
        }

        $row = $this->db->table('product_translations')
            ->select($field)
            ->where('product_id', $productId)
            ->where('locale', $this->defaultLocale)
            ->get()
            ->getRowArray();

        return trim((string) ($row[$field] ?? ''));
    }
}
