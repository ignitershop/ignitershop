<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Core\Libraries\LanguageNames;
use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Shop\Exceptions\SiteImageException;
use IgniterShop\Shop\Libraries\ImageUploads;
use IgniterShop\Shop\Services\ContentSettings;
use IgniterShop\Shop\Services\SiteImages;

/**
 * The admin form of a content page in Settings (home page, about page):
 * every field of its ContentSettings, saved together. Picture fields take
 * an upload, `lines` fields are edited as rows (`field[row][column]`) and
 * stored as `a | b` lines. With more than one language switched on, the
 * texts of each other language are a form of their own (`?lang=en`).
 */
abstract class ContentSettingsController extends BaseController
{
    public function edit(): string
    {
        $settings = $this->settings();
        $locale   = $this->translationLocale($this->request->getGet('lang'));
        $values   = $locale === null ? $settings->all() : $settings->translations($locale);
        $rows     = [];

        foreach ($settings::COLUMNS as $field => $columns) {
            $rows[$field] = $settings::splitRows($values[$field] ?? '', count($columns));
        }

        return $this->form($values, $rows, $settings->hidden(), [], $locale);
    }

    public function update(): RedirectResponse|string
    {
        $settings = $this->settings();
        $posted   = $this->request->getPost('locale');
        $locale   = $this->translationLocale($posted);

        if ($locale !== null) {
            return $this->updateTranslations($locale);
        }

        // A translation form of a language switched off since: never save
        // its texts over the default language's
        if (is_string($posted) && $posted !== '' && $posted !== ShopLocales::default()) {
            return redirect()->to(url_to($this->route()))->with('error', lang('Shop.admin.languageOff'));
        }

        $values  = $settings->normalize((array) $this->request->getPost(array_keys($settings::FIELDS)));
        $uploads = new ImageUploads($this->request);
        $errors  = $this->takeUploads($uploads, $values);
        $rows    = [];

        foreach (array_keys($settings::COLUMNS) as $field) {
            [$rows[$field], $error] = $this->submittedRows($uploads, $field);
            $values[$field]         = $settings::joinRows(array_values($rows[$field]));

            if ($error !== null) {
                $errors[$field] = $error;
            }
        }

        if (! $this->validateData($values, $settings->rules())) {
            $errors = [...$this->validator->getErrors(), ...$errors];
        }

        $hidden = $this->submittedHidden($settings);

        if ($errors !== []) {
            return $this->form($values, array_map(array_values(...), $rows), $hidden, $errors);
        }

        $settings->save($values, $hidden);

        return redirect()->to(url_to($this->route()))->with('message', lang($settings::LANG . '.saved'));
    }

    abstract protected function settings(): ContentSettings;

    /**
     * Name of the GET route of the form; the POST route adds `-update`.
     */
    abstract protected function route(): string;

    /**
     * The page on the storefront, for the preview button.
     */
    abstract protected function previewUrl(): ?string;

    /**
     * The texts of another language: only the translatable fields, an
     * empty one falls back to the default language.
     */
    private function updateTranslations(string $locale): RedirectResponse|string
    {
        $settings = $this->settings();
        $fields   = array_flip($settings::translatable());
        $values   = array_intersect_key($settings->normalize((array) $this->request->getPost(array_keys($fields))), $fields);
        $uploads  = new ImageUploads($this->request);
        $errors   = [];
        $rows     = [];

        foreach (array_keys(array_intersect_key($settings::COLUMNS, $fields)) as $field) {
            [$rows[$field], $error] = $this->submittedRows($uploads, $field);
            $values[$field]         = $settings::joinRows(array_values($rows[$field]));

            if ($error !== null) {
                $errors[$field] = $error;
            }
        }

        if (! $this->validateData($values, array_intersect_key($settings->rules(), $fields))) {
            $errors = [...$this->validator->getErrors(), ...$errors];
        }

        if ($errors !== []) {
            return $this->form($values, array_map(array_values(...), $rows), $settings->hidden(), $errors, $locale);
        }

        $settings->saveTranslations($locale, $values);

        return redirect()->to(url_to($this->route()) . '?lang=' . rawurlencode($locale))->with('message', lang($settings::LANG . '.saved'));
    }

    /**
     * The language whose translations the form edits: a switched-on
     * language other than the default one, else null (the main form).
     */
    private function translationLocale(mixed $requested): ?string
    {
        if (! is_string($requested) || $requested === ShopLocales::default() || ! ShopLocales::isEnabled($requested)) {
            return null;
        }

        return $requested;
    }

    /**
     * The switched-on languages with their names in the admin's language,
     * the default one first.
     *
     * @return array<string, string> locale => name
     */
    private function localeNames(): array
    {
        $names = [];

        foreach (ShopLocales::enabled() as $locale) {
            $names[$locale] = LanguageNames::name($locale, $this->request->getLocale());
        }

        return $names;
    }

    /**
     * Sections hidden after this save. Each switch sends `visible[section]`
     * 0 from a hidden input and 1 when checked (the later one wins); a
     * section the form did not send keeps its state.
     *
     * @return list<string>
     */
    private function submittedHidden(ContentSettings $settings): array
    {
        $visible = $this->request->getPost('visible');
        $visible = is_array($visible) ? $visible : [];
        $hidden  = [];

        foreach ($settings::hideableSections() as $section) {
            $sent = $visible[$section] ?? null;

            if ($sent === '0' || ($sent === null && ! $settings->isShown($section))) {
                $hidden[] = $section;
            }
        }

        return $hidden;
    }

    /**
     * Stores the pictures uploaded for the image fields and puts their
     * paths into the values.
     *
     * @param array<string, string> $values
     *
     * @return array<string, string> upload errors by field
     */
    private function takeUploads(ImageUploads $uploads, array &$values): array
    {
        $errors = [];

        foreach ($this->settings()::FIELDS as $field => [, $type]) {
            if ($type !== 'image') {
                continue;
            }

            try {
                $path = $uploads->take('uploads.' . $field);
            } catch (SiteImageException $e) {
                $errors[$field] = $e->getMessage();

                continue;
            }

            if ($path !== null) {
                $values[$field] = $path;
            }
        }

        return $errors;
    }

    /**
     * The rows of a `lines` field as submitted, with the pictures uploaded
     * for its image cells (`uploads[field][row][column]`) stored, and the
     * first error.
     *
     * @return array{0: array<array-key, list<string>>, 1: string|null}
     */
    private function submittedRows(ImageUploads $uploads, string $field): array
    {
        $settings = $this->settings();
        $input    = $this->request->getPost($field);
        $input    = is_array($input) ? $input : [];
        $error    = null;
        $columns  = $settings::COLUMNS[$field];

        foreach (array_keys($input) as $key) {
            foreach ($columns as $column => $type) {
                if ($type !== 'image' || ! is_array($input[$key])) {
                    continue;
                }

                try {
                    $path = $uploads->take('uploads.' . $field . '.' . $key . '.' . $column);
                } catch (SiteImageException $e) {
                    $error ??= $e->getMessage();

                    continue;
                }

                if ($path !== null) {
                    $input[$key][$column] = $path;
                }
            }
        }

        $rows = $settings::rowsFromInput($field, $input);

        return [$rows, $error ?? $settings::rowErrors($field, $rows)];
    }

    /**
     * @param array<string, string>             $form
     * @param array<string, list<list<string>>> $rows   rows of the `lines` fields
     * @param list<string>                      $hidden sections hidden from the site
     * @param array<string, string>             $errors
     * @param string|null                       $locale the language of a translation form, null for the main form
     */
    private function form(array $form, array $rows, array $hidden, array $errors = [], ?string $locale = null): string
    {
        $settings = $this->settings();

        return view('IgniterShop\Shop\Views\Admin\content_settings', [
            'lang'       => $settings::LANG,
            'action'     => url_to($this->route() . '-update'),
            'previewUrl' => $this->previewUrl(),
            'form'       => $form,
            'rows'       => $rows,
            'columns'    => $settings::COLUMNS,
            'errors'     => $errors,
            'sections'   => $settings::sections(),
            'hideable'   => $settings::hideableSections(),
            'hidden'     => $hidden,
            'locale'     => $locale,
            'locales'    => $this->localeNames(),
            'formUrl'    => url_to($this->route()),
            // A translation form shows only the texts, with the default
            // language's as placeholders
            'translatable' => $locale === null ? array_keys($settings::FIELDS) : $settings::translatable(),
            'defaults'     => $locale === null ? [] : $settings->all(),
            'images'       => new SiteImages(),
        ]);
    }
}
