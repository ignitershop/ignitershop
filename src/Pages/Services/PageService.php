<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use Config\Database;
use IgniterShop\Catalog\Libraries\Slugger;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Pages\Entities\Page;
use IgniterShop\Pages\Exceptions\PageValidationException;
use IgniterShop\Pages\Models\PageModel;
use IgniterShop\Pages\Models\PageTranslationModel;
use IgniterShop\Pages\Models\PageVersionModel;
use IgniterShop\Pages\ViewModels\PageLink;
use IgniterShop\Pages\ViewModels\PageVersion;
use IgniterShop\Pages\ViewModels\PageView;

/**
 * Content pages: writing them with their translations, reading the
 * published ones for the storefront, and the versions of their bodies.
 *
 * Versions. Whenever a published page's body changes in any locale, or a
 * page is published with a body different from its last version, a new
 * version is recorded: one page_versions row per locale, all with the same
 * number. An order stores that number (orders.terms_version) together with
 * its locale, which identifies the exact text the customer accepted.
 * Changes to titles, slugs or meta fields, and edits of an unpublished
 * page (a draft), record nothing.
 *
 * Errors of a translation are keyed like the form fields:
 * `translations.<locale>.<field>`.
 *
 * @internal
 */
final readonly class PageService
{
    use RunsInTransaction;

    /**
     * @var list<string>
     */
    public const array TRANSLATED_FIELDS = ['title', 'slug', 'body', 'meta_title', 'meta_description'];

    private PageModel $pages;
    private PageTranslationModel $translations;
    private PageVersionModel $versions;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private string $defaultLocale;

    public function __construct(
        ?PageModel $pages = null,
        ?PageTranslationModel $translations = null,
        ?PageVersionModel $versions = null,
    ) {
        $this->pages         = $pages ?? model(PageModel::class, false);
        $this->translations  = $translations ?? model(PageTranslationModel::class, false);
        $this->versions      = $versions ?? model(PageVersionModel::class, false);
        $this->db            = Database::connect();
        $this->defaultLocale = config('App')->defaultLocale;
    }

    /**
     * @param array{code?: string|null, position?: int, show_in_footer?: bool|int, is_published?: bool|int} $page
     * @param array<string, array<string, string|null>>                                                     $translations locale => title, slug, body, …
     *
     * @return int the page id
     *
     * @throws PageValidationException
     */
    public function create(array $page, array $translations): int
    {
        if (! isset($translations[$this->defaultLocale])) {
            throw PageValidationException::withErrors([
                'translations.' . $this->defaultLocale . '.title' => lang('Pages.validation.defaultLocaleRequired', [$this->defaultLocale]),
            ]);
        }

        return $this->transaction($this->db, function () use ($page, $translations): int {
            $code   = trim((string) ($page['code'] ?? ''));
            $pageId = $this->pages->insert([
                'code'           => $code === '' ? null : $code,
                'position'       => (int) ($page['position'] ?? 0),
                'show_in_footer' => (int) (bool) ($page['show_in_footer'] ?? false),
                'is_published'   => (int) (bool) ($page['is_published'] ?? false),
            ]);

            if ($pageId === false) {
                throw PageValidationException::withErrors($this->pages->errors());
            }

            $pageId = (int) $pageId;

            foreach ($translations as $locale => $fields) {
                $this->writeTranslation($pageId, (string) $locale, $fields);
            }

            $this->recordVersion($pageId);

            return $pageId;
        });
    }

    /**
     * Saves the page settings and the given locales. The code of a page
     * never changes: other domains refer to the page by it.
     *
     * @param array{position?: int, show_in_footer?: bool|int} $page
     * @param array<string, array<string, string|null>>        $translations
     *
     * @return int|null the version recorded, or null when the published body did not change
     *
     * @throws PageValidationException
     */
    public function update(int $pageId, array $page, array $translations): ?int
    {
        return $this->transaction($this->db, function () use ($pageId, $page, $translations): ?int {
            $data = array_intersect_key($page, array_flip(['position', 'show_in_footer']));

            if (isset($data['show_in_footer'])) {
                $data['show_in_footer'] = (int) (bool) $data['show_in_footer'];
            }

            if ($data !== [] && $this->pages->update($pageId, $data) === false) {
                throw PageValidationException::withErrors($this->pages->errors());
            }

            foreach ($translations as $locale => $fields) {
                $this->writeTranslation($pageId, (string) $locale, $fields);
            }

            return $this->recordVersion($pageId);
        });
    }

    /**
     * Publishes or unpublishes a page. Publishing records a version when the
     * body differs from the last one.
     *
     * @return int|null the version recorded, if any
     */
    public function setPublished(int $pageId, bool $published): ?int
    {
        return $this->transaction($this->db, function () use ($pageId, $published): ?int {
            if ($this->pages->update($pageId, ['is_published' => (int) $published]) === false) {
                throw PageValidationException::withErrors($this->pages->errors());
            }

            return $this->recordVersion($pageId);
        });
    }

    /**
     * Deletes a page without a code, with its translations and versions.
     *
     * @throws PageValidationException for a page with a code (terms, privacy, …)
     */
    public function delete(int $pageId): void
    {
        $page = $this->pages->find($pageId);

        if (! $page instanceof Page) {
            return;
        }

        if (! $page->isDeletable()) {
            throw PageValidationException::withErrors(['code' => lang('Pages.validation.hasCode')]);
        }

        $this->pages->delete($pageId);
    }

    /**
     * The current version of a published page, for an order to store as
     * the version of the terms the customer accepted. Null when the page
     * does not exist, is not published or has never been published.
     */
    public function currentVersion(string $code): ?int
    {
        $row = $this->db->table('page_versions')
            ->selectMax('page_versions.version', 'version')
            ->join('pages', 'pages.id = page_versions.page_id')
            ->where('pages.code', $code)
            ->where('pages.is_published', 1)
            ->get()
            ->getRowArray();

        return $row === null || $row['version'] === null ? null : (int) $row['version'];
    }

    /**
     * One version of a page in a locale, or in the default locale when the
     * version has no text in that locale.
     */
    public function version(string $code, int $version, string $locale): ?PageVersion
    {
        $rows = $this->db->table('page_versions')
            ->select('page_versions.*')
            ->join('pages', 'pages.id = page_versions.page_id')
            ->where('pages.code', $code)
            ->where('page_versions.version', $version)
            ->whereIn('page_versions.locale', array_values(array_unique([$locale, $this->defaultLocale])))
            ->get()
            ->getResultArray();

        $byLocale = array_column($rows, null, 'locale');
        $row      = $byLocale[$locale] ?? $byLocale[$this->defaultLocale] ?? null;

        return $row === null ? null : self::versionFromRow($row);
    }

    /**
     * Every version of a page, newest first, one entry per locale.
     *
     * @return list<PageVersion>
     */
    public function versions(int $pageId): array
    {
        $rows = $this->db->table('page_versions')
            ->where('page_id', $pageId)
            ->orderBy('version', 'DESC')
            ->orderBy('locale', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(self::versionFromRow(...), $rows);
    }

    /**
     * The published page a slug points to in a locale. A slug of the
     * default locale also resolves in another locale; the returned `slug`
     * is then that locale's own slug, for a redirect.
     */
    public function publishedBySlug(string $slug, string $locale): ?PageView
    {
        $pageId = $this->publishedOwnerOfSlug($slug, $locale);

        if ($pageId === null && $locale !== $this->defaultLocale) {
            $pageId = $this->publishedOwnerOfSlug($slug, $this->defaultLocale);
        }

        return $pageId === null ? null : $this->published($pageId, $locale);
    }

    /**
     * A published page by its code, e.g. the terms for a checkout link.
     */
    public function publishedByCode(string $code, string $locale): ?PageView
    {
        $row = $this->db->table('pages')
            ->select('id')
            ->where('code', $code)
            ->where('is_published', 1)
            ->get()
            ->getRowArray();

        return $row === null ? null : $this->published((int) $row['id'], $locale);
    }

    /**
     * Published pages marked for the footer, in footer order.
     *
     * @return list<PageLink>
     */
    public function footerLinks(string $locale): array
    {
        $pages = $this->db->table('pages')
            ->select('id, code')
            ->where('is_published', 1)
            ->where('show_in_footer', 1)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $rows  = $this->translationRows(array_map(intval(...), array_column($pages, 'id')), $locale);
        $links = [];

        foreach ($pages as $page) {
            $row = $rows[(int) $page['id']] ?? null;

            if ($row !== null) {
                $links[] = new PageLink($page['code'] === null ? null : (string) $page['code'], (string) $row['title'], (string) $row['slug']);
            }
        }

        return $links;
    }

    /**
     * Published pages for sitemap.xml: the slug in each locale the page is
     * translated to, and when the page or a translation last changed.
     *
     * @return list<array{slugs: array<string, string>, updatedAt: string|null}>
     */
    public function sitemapPages(): array
    {
        $rows = $this->db->table('page_translations')
            ->select('page_translations.page_id, page_translations.locale, page_translations.slug, page_translations.updated_at, pages.updated_at AS page_updated_at')
            ->join('pages', 'pages.id = page_translations.page_id')
            ->where('pages.is_published', 1)
            ->orderBy('pages.position', 'ASC')
            ->orderBy('pages.id', 'ASC')
            ->get()
            ->getResultArray();

        $pages = [];

        foreach ($rows as $row) {
            $pageId = (int) $row['page_id'];
            $dates  = array_filter([$pages[$pageId]['updatedAt'] ?? null, $row['updated_at'], $row['page_updated_at']], is_string(...));

            $pages[$pageId]['slugs'][(string) $row['locale']] = (string) $row['slug'];
            $pages[$pageId]['updatedAt']                      = $dates === [] ? null : max($dates);
        }

        return array_values($pages);
    }

    /**
     * Adds or updates one locale of a page. An explicit slug is normalised
     * and must be free in that locale; without one, an existing slug is
     * kept and a new one is generated from the title.
     *
     * @param array<string, string|null> $fields
     *
     * @throws PageValidationException
     */
    private function writeTranslation(int $pageId, string $locale, array $fields): void
    {
        $prefix = 'translations.' . $locale . '.';

        if (! in_array($locale, config('App')->supportedLocales, true)) {
            throw PageValidationException::withErrors([$prefix . 'title' => lang('Pages.validation.locale', [$locale])]);
        }

        $existing = $this->translations->where('page_id', $pageId)->where('locale', $locale)->first();
        $body     = str_replace(["\r\n", "\r"], "\n", trim((string) ($fields['body'] ?? '')));
        $row      = [
            'page_id'          => $pageId,
            'locale'           => $locale,
            'title'            => trim((string) ($fields['title'] ?? '')),
            'slug'             => $this->slugFor($pageId, $locale, $fields, $existing, $prefix),
            'body'             => $body === '' ? null : $body,
            'meta_title'       => self::nullable($fields['meta_title'] ?? null),
            'meta_description' => self::nullable($fields['meta_description'] ?? null),
        ];

        $saved = $existing === null
            ? $this->translations->insert($row, false)
            : $this->translations->update($existing->id, $row);

        if ($saved === false) {
            $errors = [];

            foreach ($this->translations->errors() as $field => $message) {
                $errors[$prefix . $field] = $message;
            }

            throw PageValidationException::withErrors($errors);
        }
    }

    /**
     * @param array<string, string|null> $fields
     */
    private function slugFor(int $pageId, string $locale, array $fields, ?object $existing, string $prefix): string
    {
        $given = trim((string) ($fields['slug'] ?? ''));

        if ($given !== '') {
            $slug = Slugger::slugify($given);

            if ($slug === '' || $this->slugTaken($pageId, $locale, $slug)) {
                throw PageValidationException::withErrors([$prefix . 'slug' => lang('Pages.validation.slugTaken', [$given])]);
            }

            return $slug;
        }

        if ($existing !== null) {
            return (string) $existing->slug;
        }

        $base = Slugger::slugify((string) ($fields['title'] ?? ''));

        if ($base === '') {
            throw PageValidationException::withErrors([$prefix . 'slug' => lang('Pages.validation.slugEmpty')]);
        }

        $slug   = $base;
        $number = 1;

        while ($this->slugTaken($pageId, $locale, $slug)) {
            $slug = Slugger::withSuffix($base, ++$number);
        }

        return $slug;
    }

    private function slugTaken(int $pageId, string $locale, string $slug): bool
    {
        return $this->db->table('page_translations')
            ->where('locale', $locale)
            ->where('slug', $slug)
            ->where('page_id !=', $pageId)
            ->countAllResults() > 0;
    }

    /**
     * Records a new version when the page is published and its bodies
     * differ from the last version. The page row is locked first, so two
     * saves at once cannot take the same number.
     *
     * @return int|null the new version number
     */
    private function recordVersion(int $pageId): ?int
    {
        $page = $this->db->query('SELECT is_published FROM ' . $this->db->prefixTable('pages') . ' WHERE id = ? FOR UPDATE', [$pageId])->getRowArray();

        if ($page === null || (int) $page['is_published'] !== 1) {
            return null;
        }

        $current = [];

        foreach ($this->db->table('page_translations')->where('page_id', $pageId)->get()->getResultArray() as $row) {
            $current[(string) $row['locale']] = ['title' => (string) $row['title'], 'body' => (string) $row['body']];
        }

        $latest = $this->db->table('page_versions')->selectMax('version', 'version')->where('page_id', $pageId)->get()->getRowArray();
        $latest = $latest === null || $latest['version'] === null ? 0 : (int) $latest['version'];

        if ($latest > 0) {
            $previous = [];

            foreach ($this->db->table('page_versions')->where('page_id', $pageId)->where('version', $latest)->get()->getResultArray() as $row) {
                $previous[(string) $row['locale']] = (string) $row['body'];
            }

            $bodies = array_map(static fn (array $translation): string => $translation['body'], $current);
            ksort($bodies);
            ksort($previous);

            if ($bodies === $previous) {
                return null;
            }
        }

        $version     = $latest + 1;
        $publishedAt = Time::now()->toDateTimeString();

        foreach ($current as $locale => $translation) {
            $this->versions->insert([
                'page_id'      => $pageId,
                'locale'       => $locale,
                'version'      => $version,
                'title'        => $translation['title'],
                'body'         => $translation['body'],
                'published_at' => $publishedAt,
            ]);
        }

        return $version;
    }

    private function publishedOwnerOfSlug(string $slug, string $locale): ?int
    {
        $row = $this->db->table('page_translations')
            ->select('page_translations.page_id')
            ->join('pages', 'pages.id = page_translations.page_id')
            ->where('page_translations.locale', $locale)
            ->where('page_translations.slug', $slug)
            ->where('pages.is_published', 1)
            ->get()
            ->getRowArray();

        return $row === null ? null : (int) $row['page_id'];
    }

    private function published(int $pageId, string $locale): ?PageView
    {
        $page = $this->db->table('pages')->where('id', $pageId)->where('is_published', 1)->get()->getRowArray();
        $row  = $this->translationRows([$pageId], $locale)[$pageId] ?? null;

        if ($page === null || $row === null) {
            return null;
        }

        return new PageView(
            $pageId,
            $page['code'] === null ? null : (string) $page['code'],
            (string) $row['title'],
            (string) $row['slug'],
            (string) $row['body'],
            (string) $row['meta_title'],
            (string) $row['meta_description'],
        );
    }

    /**
     * The translation row of each page in the locale, or in the default
     * locale where the page has none in that locale. Whole rows, so one
     * page never mixes two languages.
     *
     * @param list<int> $pageIds
     *
     * @return array<int, array<string, mixed>>
     */
    private function translationRows(array $pageIds, string $locale): array
    {
        if ($pageIds === []) {
            return [];
        }

        $rows = $this->db->table('page_translations')
            ->whereIn('page_id', $pageIds)
            ->whereIn('locale', array_values(array_unique([$locale, $this->defaultLocale])))
            ->get()
            ->getResultArray();

        $byPage = [];

        foreach ($rows as $row) {
            $pageId = (int) $row['page_id'];

            if ($row['locale'] === $locale || ! isset($byPage[$pageId])) {
                $byPage[$pageId] = $row;
            }
        }

        return $byPage;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function versionFromRow(array $row): PageVersion
    {
        return new PageVersion(
            (int) $row['page_id'],
            (int) $row['version'],
            (string) $row['locale'],
            (string) $row['title'],
            (string) $row['body'],
            Time::parse((string) $row['published_at']),
        );
    }

    private static function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
