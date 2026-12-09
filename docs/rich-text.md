# Formatted descriptions

Product and category descriptions are written in Markdown (CommonMark). The admin form has buttons for bold, italic, headings, bulleted and numbered lists and links, a short syntax hint and a live preview. The storefront shows them formatted. What is stored is text, never HTML, so there is nothing to sanitise.

## Rendering

`service('richText')` returns `Contracts\RichTextInterface`, by default `Libraries\MarkdownText` (league/commonmark):

- `toHtml()`: HTML for the storefront (`ProductView::descriptionHtml()`, `CategoryView::descriptionHtml()`), printed without escaping inside `.rich-text`.
- `toText()`: one line of plain text without formatting or tags, for JSON-LD, the meta description suggester, search indexing and feeds.

Safety rules of the default renderer:

- Raw HTML in the text is escaped and shows as typed.
- `javascript:`, `vbscript:`, `file:` and `data:` links are dropped.
- External links get `rel="nofollow noopener noreferrer"`.
- Images render as their alt text: no hotlinking or tracking pixels.
- Headings move down by `headingOffset` levels, so `#` becomes an `<h3>` under the page's `<h1>` and the "Description" `<h2>`.
- A single line break stays a line break, so descriptions written as plain text before look the same.

## Admin

A translated field of type `richtext` (`Views/Admin/partials/translation_field`) gets the formatting buttons (`public/assets/js/markdown-editor.js`, Alpine `markdownEditor`) and a collapsed preview that htmx loads from `admin/catalog/rich-text-preview` while typing. Without JavaScript the textarea and the hint still work.

## Storefront styles

`.rich-text` in `resources/css/storefront.css` styles paragraphs, lists, headings, links and quotes with the design tokens. The admin preview uses `.rich-text-preview` in `public/assets/css/admin.css`.

## Configuration and extension points

`IgniterShop\Catalog\Config\RichText`, overridable in `.env` with the prefix `richText.`:

| Key | Default | Meaning |
|---|---|---|
| `renderer` | `MarkdownText` | class implementing `RichTextInterface` |
| `headingOffset` | 2 | levels added to Markdown headings |
| `maxNesting` | 10 | deepest nesting of lists and quotes |

An installation that prefers another format (for example a WYSIWYG editor storing sanitised HTML) implements `RichTextInterface` and sets `richtext.renderer`.
