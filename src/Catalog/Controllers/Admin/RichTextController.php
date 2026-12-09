<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

/**
 * The preview under a formatted description field (products, categories):
 * the text being typed, rendered as the storefront will show it. Loaded by
 * htmx with the field's language tab included.
 */
class RichTextController extends AdminController
{
    public const array FIELDS = ['description'];

    public function preview(): string
    {
        $locale = (string) $this->request->getGet('locale');
        $locale = in_array($locale, $this->locales(), true) ? $locale : $this->defaultLocale();
        $name   = (string) $this->request->getGet('field');
        $name   = in_array($name, self::FIELDS, true) ? $name : 'description';

        $fields = ((array) $this->request->getGet('translations'))[$locale] ?? [];
        $text   = is_array($fields) && is_string($fields[$name] ?? null) ? $fields[$name] : '';

        return view('IgniterShop\Catalog\Views\Admin\partials\rich_text_preview', [
            'html' => service('richText')->toHtml($text),
        ]);
    }
}
