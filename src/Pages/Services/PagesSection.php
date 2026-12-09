<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Contracts\CatalogSectionInterface;
use IgniterShop\Pages\Exceptions\PageValidationException;

/**
 * The content pages in catalog:export, with their texts in every locale:
 *
 *     "pages": [
 *       {"code": "terms", "published": true, "footer": true, "position": 1,
 *        "title": {"sk": "…", "en": "…"}, "slug": {"sk": "…"}, "body": {"sk": "…"},
 *        "meta_title": {"sk": "…"}, "meta_description": {"sk": "…"}}
 *     ]
 *
 * On import a page is matched by its code, a page without a code by its
 * slug in the default locale; what matches is updated through PageService,
 * so a changed published text records a new version, the rest is created.
 * Pictures inside the bodies are not carried.
 */
class PagesSection implements CatalogSectionInterface
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    public function __construct(private readonly PageService $pages = new PageService())
    {
        $this->db = Database::connect();
    }

    public function key(): string
    {
        return 'pages';
    }

    public function export(): array
    {
        $pages = $this->db->table('pages')->orderBy('position')->orderBy('id')->get()->getResultArray();

        if ($pages === []) {
            return ['data' => [], 'files' => []];
        }

        $locales = array_values(array_unique([config('App')->defaultLocale, ...config('App')->supportedLocales]));
        $order   = array_flip($locales);
        $rows    = $this->db->table('page_translations')->whereIn('page_id', array_column($pages, 'id'))->get()->getResultArray();
        usort($rows, static fn (array $a, array $b): int => ($order[$a['locale']] ?? 99) <=> ($order[$b['locale']] ?? 99));

        $texts = [];

        foreach ($rows as $row) {
            foreach (PageService::TRANSLATED_FIELDS as $field) {
                $value = $row[$field] ?? null;

                if (is_string($value) && trim($value) !== '') {
                    $texts[(int) $row['page_id']][$field][(string) $row['locale']] = $value;
                }
            }
        }

        $data = [];

        foreach ($pages as $page) {
            $entry = $page['code'] === null ? [] : ['code' => (string) $page['code']];

            $data[] = $entry + [
                'published' => (int) $page['is_published'] === 1,
                'footer'    => (int) $page['show_in_footer'] === 1,
                'position'  => (int) $page['position'],
            ] + ($texts[(int) $page['id']] ?? []);
        }

        return ['data' => $data, 'files' => []];
    }

    public function import(array $data, string $directory): array
    {
        $log     = [];
        $created = 0;
        $updated = 0;

        foreach ($data as $index => $page) {
            if (! is_array($page)) {
                continue;
            }

            $label = is_string($page['code'] ?? null) ? $page['code'] : '#' . ((int) $index + 1);

            try {
                if ($this->importPage($page)) {
                    $created++;
                } else {
                    $updated++;
                }
            } catch (PageValidationException $e) {
                $log[] = 'Page ' . $label . ': ' . implode(' ', $e->getErrors());
            }
        }

        $log[] = sprintf('Pages: %d new, %d updated', $created, $updated);

        return $log;
    }

    /**
     * @param array<array-key, mixed> $page
     *
     * @return bool whether the page was created
     */
    private function importPage(array $page): bool
    {
        $translations = $this->translations($page);
        $default      = config('App')->defaultLocale;
        $code         = is_string($page['code'] ?? null) ? trim($page['code']) : '';
        $published    = ($page['published'] ?? false) === true;
        $settings     = [
            'position'       => is_int($page['position'] ?? null) ? $page['position'] : 0,
            'show_in_footer' => ($page['footer'] ?? false) === true,
        ];

        if (! isset($translations[$default]['title'])) {
            throw PageValidationException::withErrors(['translations.' . $default . '.title' => lang('Pages.validation.defaultLocaleRequired', [$default])]);
        }

        $pageId = $this->existing($code, (string) ($translations[$default]['slug'] ?? ''));

        if ($pageId === null) {
            $this->pages->create(['code' => $code === '' ? null : $code, 'is_published' => $published, ...$settings], $translations);

            return true;
        }

        $this->pages->update($pageId, $settings, $translations);
        $this->pages->setPublished($pageId, $published);

        return false;
    }

    /**
     * The page with this code, or for a page without a code the one with
     * this slug in the default locale.
     */
    private function existing(string $code, string $slug): ?int
    {
        if ($code !== '') {
            $id = $this->db->table('pages')->select('id')->where('code', $code)->get()->getRow('id');

            return $id === null ? null : (int) $id;
        }

        if ($slug === '') {
            return null;
        }

        $id = $this->db->table('page_translations t')
            ->select('t.page_id')
            ->join('pages p', 'p.id = t.page_id')
            ->where('p.code')
            ->where('t.locale', config('App')->defaultLocale)
            ->where('t.slug', $slug)
            ->get()
            ->getRow('page_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * {"title": {"sk": "…"}, …} as locale => field => text, for supported
     * locales only.
     *
     * @param array<array-key, mixed> $page
     *
     * @return array<string, array<string, string>>
     */
    private function translations(array $page): array
    {
        $translations = [];

        foreach (PageService::TRANSLATED_FIELDS as $field) {
            foreach ((array) ($page[$field] ?? []) as $locale => $value) {
                if (in_array($locale, config('App')->supportedLocales, true) && is_string($value) && trim($value) !== '') {
                    $translations[(string) $locale][$field] = $value;
                }
            }
        }

        return $translations;
    }
}
