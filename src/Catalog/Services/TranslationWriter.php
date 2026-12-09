<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\Slugger;
use IgniterShop\Catalog\Models\TranslationModel;

/**
 * Writes one locale of a translatable record, with a slug that is unique
 * within that locale.
 *
 * A slug given explicitly is normalised and must be free; a slug generated
 * from the name gets "-2", "-3", … until it is. On update an existing slug
 * is kept unless a new one is given, so published URLs stay stable when a
 * name is corrected. A replaced slug is kept in the model's slug redirects
 * table, so the storefront answers the old URL with a 301.
 *
 * @internal
 */
final class TranslationWriter
{
    /**
     * @param TranslationModel     $model    e.g. ProductTranslationModel
     * @param string               $ownerKey e.g. product_id
     * @param array<string, mixed> $fields   name, slug and the other translated fields
     * @param bool                 $hasSlug  whether this table has a slug column
     *
     * @throws CatalogValidationException
     */
    public function save(TranslationModel $model, string $ownerKey, int $ownerId, string $locale, array $fields, bool $hasSlug = true): void
    {
        if (! in_array($locale, config('App')->supportedLocales, true)) {
            throw CatalogValidationException::withErrors(['locale' => lang('Catalog.validation.locale', [$locale])]);
        }

        $existing = $model->where($ownerKey, $ownerId)->where('locale', $locale)->first();
        $row      = array_merge($fields, [$ownerKey => $ownerId, 'locale' => $locale]);

        if ($hasSlug) {
            $row['slug'] = $this->slugFor($model, $ownerKey, $ownerId, $locale, $fields, $existing);
        }

        if ($existing === null) {
            $saved = $model->insert($row, false);
        } else {
            $saved = $model->update($existing->id, $row);
        }

        if ($saved === false) {
            throw CatalogValidationException::withErrors($model->errors());
        }

        if ($hasSlug) {
            $this->recordSlugChange($model, $ownerKey, $ownerId, $locale, $existing === null ? null : (string) $existing->slug, $row['slug']);
        }
    }

    /**
     * Removes one locale of a record, e.g. when the admin takes a
     * translation away. The default locale always stays. The row is deleted
     * through the model, so its audit and change events run.
     *
     * @throws CatalogValidationException for the default or an unknown locale
     */
    public function delete(TranslationModel $model, string $ownerKey, int $ownerId, string $locale): void
    {
        if ($locale === config('App')->defaultLocale || ! in_array($locale, config('App')->supportedLocales, true)) {
            throw CatalogValidationException::withErrors(['locale' => lang('Catalog.validation.locale', [$locale])]);
        }

        $existing = $model->where($ownerKey, $ownerId)->where('locale', $locale)->first();

        if ($existing !== null) {
            $model->delete($existing->id);
        }
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function slugFor(TranslationModel $model, string $ownerKey, int $ownerId, string $locale, array $fields, ?object $existing): string
    {
        $given = trim((string) ($fields['slug'] ?? ''));

        if ($given !== '') {
            $slug = Slugger::slugify($given);

            if ($slug === '' || $this->taken($model, $ownerKey, $ownerId, $locale, $slug)) {
                throw CatalogValidationException::withErrors(['slug' => lang('Catalog.validation.slugTaken', [$given])]);
            }

            return $slug;
        }

        if ($existing !== null) {
            return (string) $existing->slug;
        }

        $base = Slugger::slugify((string) ($fields['name'] ?? ''));

        if ($base === '') {
            throw CatalogValidationException::withErrors(['slug' => lang('Catalog.validation.slugEmpty')]);
        }

        $slug   = $base;
        $number = 1;

        while ($this->taken($model, $ownerKey, $ownerId, $locale, $slug)) {
            $slug = Slugger::withSuffix($base, ++$number);
        }

        return $slug;
    }

    /**
     * Keeps a replaced slug as a redirect to the owner, and drops a
     * redirect for the slug now live (the owner took a former slug back,
     * or another record reuses it: the live slug wins).
     */
    private function recordSlugChange(TranslationModel $model, string $ownerKey, int $ownerId, string $locale, ?string $oldSlug, string $newSlug): void
    {
        $table = $model->slugRedirectsTable();

        if ($table === null) {
            return;
        }

        $model->builder($table)->where('locale', $locale)->where('slug', $newSlug)->delete();

        if ($oldSlug === null || $oldSlug === $newSlug) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        // The latest record to drop a slug owns its redirect.
        $model->builder($table)->where('locale', $locale)->where('slug', $oldSlug)->delete();
        $model->builder($table)->insert([
            $ownerKey    => $ownerId,
            'locale'     => $locale,
            'slug'       => $oldSlug,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function taken(TranslationModel $model, string $ownerKey, int $ownerId, string $locale, string $slug): bool
    {
        return $model->builder()
            ->where('locale', $locale)
            ->where('slug', $slug)
            ->where($ownerKey . ' !=', $ownerId)
            ->countAllResults() > 0;
    }
}
