<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use IgniterShop\Catalog\Config\Seo;
use IgniterShop\Catalog\Data\MetaSubject;
use IgniterShop\Catalog\Libraries\Slugger;

/**
 * The search result preview in the category and product forms: what a
 * search engine would show for the texts being typed, with the suggested
 * title and description the storefront uses when the fields stay empty.
 * Loaded by htmx from the language tab it belongs to.
 */
class SeoController extends AdminController
{
    public function preview(): string
    {
        $locale = (string) $this->request->getGet('locale');
        $locale = in_array($locale, $this->locales(), true) ? $locale : $this->defaultLocale();
        $kind   = $this->request->getGet('kind') === MetaSubject::PRODUCT ? MetaSubject::PRODUCT : MetaSubject::CATEGORY;

        /** @var array<string, mixed> $fields */
        $fields = ((array) $this->request->getGet('translations'))[$locale] ?? [];
        $field  = static fn (string $name): string => trim(is_string($fields[$name] ?? null) ? $fields[$name] : '');

        // A product is described by its short description first
        $text = $kind === MetaSubject::PRODUCT && $field('short_description') !== '' ? $field('short_description') : $field('description');

        $config     = config(Seo::class);
        $suggestion = $config->makeSuggester()->suggest(new MetaSubject($kind, $field('name'), $text, $locale));
        $slug       = Slugger::slugify($field('slug') !== '' ? $field('slug') : $field('name'));

        return view('IgniterShop\Catalog\Views\Admin\partials\seo_preview', [
            'locale'            => $locale,
            'title'             => $field('meta_title') !== '' ? $field('meta_title') : $suggestion->title,
            'description'       => $field('meta_description') !== '' ? $field('meta_description') : $suggestion->description,
            'host'              => (string) parse_url(base_url(), PHP_URL_HOST),
            'slug'              => $slug,
            'suggestion'        => $suggestion,
            'ownTitle'          => $field('meta_title'),
            'ownDescription'    => $field('meta_description'),
            'titleLength'       => $config->titleLength,
            'descriptionLength' => $config->descriptionLength,
        ]);
    }
}
