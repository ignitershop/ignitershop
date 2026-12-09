<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Languages\Services\ShopLanguages;
use IgniterShop\Pages\Entities\Page;
use IgniterShop\Pages\Exceptions\PageValidationException;
use IgniterShop\Pages\Models\PageModel;
use IgniterShop\Pages\Models\PageTranslationModel;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Pages\ViewModels\PageVersion;

/**
 * Content pages: list, create, edit, publish and unpublish, delete, and
 * the published versions of a page.
 *
 * New pages start unpublished; only publishing changes that ("Save and
 * publish" in the form saves first), so there is one way to put a page live. Forms are re-rendered with the
 * submitted values and the errors when validation fails.
 */
class PageController extends BaseController
{
    public function index(): string
    {
        $pages    = model(PageModel::class, false)->withAllTranslations()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
        $versions = $this->currentVersions();
        $rows     = [];

        foreach ($pages as $page) {
            $rows[] = [
                'id'           => (int) $page->id,
                'title'        => $this->translated($page, 'title'),
                'slug'         => $this->translated($page, 'slug'),
                'code'         => $page->code,
                'isPublished'  => $page->is_published,
                'showInFooter' => $page->show_in_footer,
                'position'     => $page->position,
                'version'      => $versions[(int) $page->id] ?? null,
            ];
        }

        return view('IgniterShop\Pages\Views\Admin\index', ['rows' => $rows]);
    }

    public function new(): string
    {
        return $this->form(null, [
            'code'           => '',
            'position'       => '0',
            'show_in_footer' => '0',
            'translations'   => $this->translationValues(null),
        ]);
    }

    public function create(): RedirectResponse|string
    {
        return $this->store(false);
    }

    /**
     * "Save and publish" of a new page.
     */
    public function createAndPublish(): RedirectResponse|string
    {
        return $this->store(true);
    }

    public function edit(int $pageId): string
    {
        $page = $this->findPage($pageId);

        return $this->form($page, [
            'code'           => (string) $page->code,
            'position'       => (string) $page->position,
            'show_in_footer' => $page->show_in_footer ? '1' : '0',
            'translations'   => $this->translationValues($page),
        ]);
    }

    public function update(int $pageId): RedirectResponse|string
    {
        return $this->save($pageId, false);
    }

    /**
     * "Save and publish" of an existing page: saved, then published.
     */
    public function updateAndPublish(int $pageId): RedirectResponse|string
    {
        return $this->save($pageId, true);
    }

    public function publish(int $pageId): RedirectResponse
    {
        $this->findPage($pageId);
        (new PageService())->setPublished($pageId, true);

        return redirect()->to(url_to('admin-page-edit', $pageId))->with('message', lang('Pages.admin.published'));
    }

    public function unpublish(int $pageId): RedirectResponse
    {
        $this->findPage($pageId);
        (new PageService())->setPublished($pageId, false);

        return redirect()->to(url_to('admin-page-edit', $pageId))->with('message', lang('Pages.admin.unpublished'));
    }

    public function delete(int $pageId): RedirectResponse
    {
        $this->findPage($pageId);

        try {
            (new PageService())->delete($pageId);
        } catch (PageValidationException) {
            return redirect()->to(url_to('admin-page-edit', $pageId))->with('error', lang('Pages.validation.hasCode'));
        }

        return redirect()->to(url_to('admin-pages'))->with('message', lang('Pages.admin.deleted'));
    }

    /**
     * Every locale of one published version, exactly as it was published.
     */
    public function version(int $pageId, int $version): string
    {
        $page    = $this->findPage($pageId);
        $entries = array_values(array_filter(
            (new PageService())->versions($pageId),
            static fn (PageVersion $entry): bool => $entry->version === $version,
        ));

        if ($entries === []) {
            throw PageNotFoundException::forPageNotFound();
        }

        return view('IgniterShop\Pages\Views\Admin\version', [
            'page'    => $page,
            'title'   => $this->translated($page, 'title'),
            'version' => $version,
            'entries' => $entries,
        ]);
    }

    /**
     * Creates a page from the form; with $publish it goes live right away.
     */
    private function store(bool $publish): RedirectResponse|string
    {
        if (! $this->validate($this->rules(true))) {
            return $this->form(null, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $pageId = (new PageService())->create([
                'code'           => $this->postString('code'),
                'position'       => (int) $this->postString('position'),
                'show_in_footer' => $this->postString('show_in_footer') === '1',
            ], $this->postedTranslations());
        } catch (PageValidationException $e) {
            return $this->form(null, $this->request->getPost(), $e->getErrors());
        }

        if ($publish) {
            (new PageService())->setPublished($pageId, true);
        }

        return redirect()->to(url_to('admin-page-edit', $pageId))->with('message', lang($publish ? 'Pages.admin.published' : 'Pages.admin.created'));
    }

    /**
     * Saves a page from the form; with $publish a draft is published after
     * it is saved (a published page publishes changed text on save anyway).
     */
    private function save(int $pageId, bool $publish): RedirectResponse|string
    {
        $page = $this->findPage($pageId);

        if (! $this->validate($this->rules(false))) {
            return $this->form($page, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $version = (new PageService())->update($pageId, [
                'position'       => (int) $this->postString('position'),
                'show_in_footer' => $this->postString('show_in_footer') === '1',
            ], $this->postedTranslations());
        } catch (PageValidationException $e) {
            return $this->form($page, $this->request->getPost(), $e->getErrors());
        }

        if ($publish && ! $page->is_published) {
            (new PageService())->setPublished($pageId, true);

            return redirect()->to(url_to('admin-page-edit', $pageId))->with('message', lang('Pages.admin.published'));
        }

        $message = $version === null ? lang('Pages.admin.updated') : lang('Pages.admin.updatedWithVersion', [$version]);

        return redirect()->to(url_to('admin-page-edit', $pageId))->with('message', $message);
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    private function rules(bool $creating): array
    {
        $rules = [
            'position'       => ['label' => lang('Pages.fields.position'), 'rules' => 'permit_empty|integer'],
            'show_in_footer' => ['label' => lang('Pages.fields.show_in_footer'), 'rules' => 'permit_empty|in_list[0,1]'],
        ];

        if ($creating) {
            $rules['code'] = [
                'label'  => lang('Pages.fields.code'),
                'rules'  => 'permit_empty|max_length[50]|regex_match[/\A[a-z0-9_-]+\z/]|is_unique[pages.code]',
                'errors' => ['regex_match' => lang('Pages.validation.code'), 'is_unique' => lang('Pages.validation.codeTaken')],
            ];
        }

        $fieldRules = [
            'title'            => 'max_length[191]',
            'slug'             => 'max_length[191]',
            'body'             => 'max_length[' . PageTranslationModel::BODY_MAX_LENGTH . ']',
            'meta_title'       => 'max_length[191]',
            'meta_description' => 'max_length[255]',
        ];

        /** @var array<string, array<string, mixed>> $posted */
        $posted = (array) $this->request->getPost('translations');

        foreach ($this->locales() as $locale) {
            $filled = false;

            foreach (array_keys($fieldRules) as $field) {
                if (trim((string) ($posted[$locale][$field] ?? '')) !== '') {
                    $filled = true;
                }
            }

            foreach ($fieldRules as $field => $fieldRule) {
                // The default locale needs a title; another one only when
                // any of its fields is filled.
                $required = $field === 'title' && ($locale === $this->defaultLocale() || $filled);

                $rules['translations.' . $locale . '.' . $field] = [
                    'label' => lang('Pages.fields.' . $field) . ' (' . strtoupper($locale) . ')',
                    'rules' => ($required ? 'required|' : 'permit_empty|') . $fieldRule,
                ];
            }
        }

        return $rules;
    }

    /**
     * The submitted translations of locales that have a title.
     *
     * @return array<string, array<string, string|null>>
     */
    private function postedTranslations(): array
    {
        /** @var array<string, array<string, mixed>> $posted */
        $posted       = (array) $this->request->getPost('translations');
        $translations = [];

        foreach ($this->locales() as $locale) {
            if (trim((string) ($posted[$locale]['title'] ?? '')) === '') {
                continue;
            }

            foreach (PageService::TRANSLATED_FIELDS as $field) {
                $value = $posted[$locale][$field] ?? '';

                $translations[$locale][$field] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $translations;
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function form(?Page $page, array $form, array $errors = []): string
    {
        $pageId = $page === null ? null : (int) $page->id;

        return view('IgniterShop\Pages\Views\Admin\form', [
            'page'     => $page,
            'title'    => $page === null ? lang('Pages.admin.new') : $this->translated($page, 'title'),
            'form'     => $form,
            'errors'   => $errors,
            'locales'  => $this->locales(),
            'action'   => $pageId === null ? url_to('admin-page-create') : url_to('admin-page-update', $pageId),
            'versions' => $pageId === null ? [] : (new PageService())->versions($pageId),
            'viewUrl'  => $page !== null && $page->is_published ? url_to('page', $this->translated($page, 'slug')) : null,
        ]);
    }

    /**
     * Translations of a page as form values: locale => field => value.
     *
     * @return array<string, array<string, string>>
     */
    private function translationValues(?Page $page): array
    {
        /** @var array<string, object> $translations */
        $translations = $page === null ? [] : ($page->translations ?? []);
        $values       = [];

        foreach ($this->locales() as $locale) {
            foreach (PageService::TRANSLATED_FIELDS as $field) {
                $values[$locale][$field] = (string) ($translations[$locale]->{$field} ?? '');
            }
        }

        return $values;
    }

    /**
     * A translated field in the admin's locale, falling back to the
     * default locale and then to any locale that has it.
     */
    private function translated(Page $page, string $field): string
    {
        /** @var array<string, object> $translations */
        $translations = $page->translations ?? [];

        foreach ([$this->request->getLocale(), $this->defaultLocale(), ...array_keys($translations)] as $locale) {
            $value = (string) ($translations[$locale]->{$field} ?? '');

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * The current version number of each page that has one.
     *
     * @return array<int, int>
     */
    private function currentVersions(): array
    {
        $rows = Database::connect()->table('page_versions')
            ->select('page_id')
            ->selectMax('version', 'version')
            ->groupBy('page_id')
            ->get()
            ->getResultArray();

        $versions = [];

        foreach ($rows as $row) {
            $versions[(int) $row['page_id']] = (int) $row['version'];
        }

        return $versions;
    }

    /**
     * The shop's enabled languages, the default one first (Settings ›
     * Languages). A language switched off keeps its texts but is not offered.
     *
     * @return list<string>
     */
    private function locales(): array
    {
        return (new ShopLanguages())->enabled();
    }

    private function defaultLocale(): string
    {
        return config('App')->defaultLocale;
    }

    private function postString(string $key): string
    {
        $value = $this->request->getPost($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function findPage(int $pageId): Page
    {
        $page = model(PageModel::class, false)->withAllTranslations()->find($pageId);

        if (! $page instanceof Page) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $page;
    }
}
