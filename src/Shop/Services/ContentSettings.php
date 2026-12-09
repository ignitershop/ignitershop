<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Catalog\Services\SettingsSection;

/**
 * Texts and pictures of a content page set in the admin (the home page,
 * the about page) and stored by codeigniter4/settings under GROUP, with
 * the defaults in that group's config class. The admin form is built from
 * FIELDS: field => [section, type, max length]. Types: text, textarea,
 * url (absolute https or a path on this site), image (a picture under
 * public/), lines (rows of cells, stored as `a | b` lines; COLUMNS names
 * the cells).
 *
 * Texts can be translated: the value of another language than the default
 * one is stored in the settings context `lang:<locale>` (CONTEXT_PREFIX)
 * and falls back to the default language's value while it is empty.
 * Pictures and links are shared by every language.
 *
 * @internal
 */
abstract class ContentSettings
{
    /**
     * Settings group, e.g. `Home` for IgniterShop\Shop\Config\Home.
     */
    public const string GROUP = '';

    /**
     * Language prefix of the form: `<LANG>.fields.<field>`, `.sections.…`.
     */
    public const string LANG = '';

    /**
     * @var array<string, array{0: string, 1: string, 2: int}>
     */
    public const array FIELDS = [];

    /**
     * Cells of each `lines` field in order: field => column => type (text,
     * image, url, https). The admin edits them as rows; they are stored as
     * one line per row with the cells joined by ` | `.
     *
     * @var array<string, array<string, string>>
     */
    public const array COLUMNS = [];

    /**
     * Sections that cannot be hidden (the one that makes the page).
     *
     * @var list<string>
     */
    public const array ALWAYS_SHOWN = [];

    /**
     * Settings context of a language's texts: `lang:en` (catalog:export
     * carries them as `translations`).
     */
    public const string CONTEXT_PREFIX = SettingsSection::LANGUAGE_CONTEXT;

    /**
     * Separator of the cells in a stored line.
     */
    public const string CELL_SEPARATOR = ' | ';

    /**
     * An absolute https URL, or a path on this site (`/b2b`).
     */
    public const string URL_PATTERN = '/\A(https:\/\/[^\s<>"]+|\/[^\s<>"]*)\z/';

    /**
     * A picture under public/, never outside it.
     */
    public const string IMAGE_PATTERN = SettingsSection::IMAGE_PATTERN;

    protected readonly Settings $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? service('settings');
    }

    /**
     * Fields grouped by form section: section => field => {type, max}.
     *
     * @return array<string, array<string, array{type: string, max: int}>>
     */
    public static function sections(): array
    {
        $sections = [];

        foreach (static::FIELDS as $field => [$section, $type, $max]) {
            $sections[$section][$field] = ['type' => $type, 'max' => $max];
        }

        return $sections;
    }

    /**
     * Fields with a text per language: text and textarea fields, and
     * `lines` fields of text cells only (a row with a picture or a link is
     * shared, as its picture would be).
     *
     * @return list<string>
     */
    public static function translatable(): array
    {
        $fields = [];

        foreach (static::FIELDS as $field => [, $type]) {
            $textCells = $type === 'lines' && array_diff(static::COLUMNS[$field] ?? ['image'], ['text']) === [];

            if (in_array($type, ['text', 'textarea'], true) || $textCells) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * The settings context of a language's texts; null for the default
     * language, whose texts are the shop-wide values.
     */
    public static function context(string $locale): ?string
    {
        return $locale === config('App')->defaultLocale || $locale === '' ? null : self::CONTEXT_PREFIX . $locale;
    }

    /**
     * A field's value as a page in $locale shows it: the translation when
     * the field has one there, else the default language's value (or its
     * config default).
     */
    public function value(string $field, ?string $locale = null): string
    {
        $context = $locale !== null && in_array($field, static::translatable(), true) ? static::context($locale) : null;
        $value   = $this->settings->get(static::GROUP . '.' . $field, $context);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * The translations of $locale, one per translatable field; empty where
     * the field has none (a translation equal to the default text counts
     * as none: the page shows the same).
     *
     * @return array<string, string>
     */
    public function translations(string $locale): array
    {
        $context = static::context($locale);
        $values  = [];

        foreach (static::translatable() as $field) {
            $default = $this->settings->get(static::GROUP . '.' . $field);
            $value   = $context === null ? $default : $this->settings->get(static::GROUP . '.' . $field, $context);

            $values[$field] = is_scalar($value) && ($context === null || $value !== $default) ? (string) $value : '';
        }

        return $values;
    }

    /**
     * Stores the translations of $locale (not the default language); an
     * empty one is removed, so the default language's text shows again.
     * Triggers `settings.saved` (GROUP, before, after) with the fields as
     * `field (locale)` for the audit log.
     *
     * @param array<string, string> $values normalize()d and validated
     */
    public function saveTranslations(string $locale, array $values): void
    {
        $context = static::context($locale);

        if ($context === null) {
            return;
        }

        $label  = static fn (array $texts): array => array_combine(array_map(static fn (string $field): string => $field . ' (' . $locale . ')', array_keys($texts)), $texts);
        $before = $this->translations($locale);

        foreach (array_intersect_key($values, array_flip(static::translatable())) as $field => $value) {
            if ($value === '') {
                $this->settings->forget(static::GROUP . '.' . $field, $context);
            } else {
                $this->settings->set(static::GROUP . '.' . $field, $value, $context);
            }
        }

        Events::trigger('settings.saved', static::GROUP, $label($before), $label($this->translations($locale)));
    }

    /**
     * Sections the admin can hide from the site, in form order.
     *
     * @return list<string>
     */
    public static function hideableSections(): array
    {
        return array_values(array_diff(array_keys(static::sections()), static::ALWAYS_SHOWN));
    }

    /**
     * Sections hidden from the site (`<GROUP>.hidden`, a list of section
     * keys); unknown keys are ignored. Default: none.
     *
     * @return list<string>
     */
    public function hidden(): array
    {
        $hidden = $this->settings->get(static::GROUP . '.hidden');

        return is_array($hidden) ? array_values(array_intersect(static::hideableSections(), $hidden)) : [];
    }

    public function isShown(string $section): bool
    {
        return ! in_array($section, $this->hidden(), true);
    }

    /**
     * Every field with its stored value or its default.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $values = [];

        foreach (array_keys(static::FIELDS) as $field) {
            $value          = $this->settings->get(static::GROUP . '.' . $field);
            $values[$field] = is_scalar($value) ? (string) $value : '';
        }

        return $values;
    }

    /**
     * Validation rules of each field, without labels (also what
     * catalog:import checks an imported value against).
     *
     * @return array<string, string>
     */
    public static function ruleStrings(): array
    {
        $rules = [];

        foreach (static::FIELDS as $field => [, $type, $max]) {
            $rules[$field] = 'permit_empty|max_length[' . $max . ']' . match ($type) {
                'url'   => '|regex_match[' . self::URL_PATTERN . ']',
                'image' => '|regex_match[' . self::IMAGE_PATTERN . ']',
                default => '',
            };
        }

        return $rules;
    }

    /**
     * @return array<string, array{label: string, rules: string, errors?: array<string, string>}>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (static::ruleStrings() as $field => $ruleString) {
            $rule = ['label' => lang(static::LANG . '.fields.' . $field), 'rules' => $ruleString];
            $type = static::FIELDS[$field][1];

            if ($type === 'url') {
                $rule['errors'] = ['regex_match' => lang('Shop.homeAdmin.invalidUrl')];
            } elseif ($type === 'image') {
                $rule['errors'] = ['regex_match' => lang('Shop.admin.invalidLogo')];
            }

            $rules[$field] = $rule;
        }

        return $rules;
    }

    /**
     * Submitted values, trimmed; one-line fields get whitespace folded,
     * a leading slash of a picture path is dropped.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (static::FIELDS as $field => [, $type]) {
            $value = $input[$field] ?? '';
            $value = trim(is_scalar($value) ? str_replace("\r\n", "\n", (string) $value) : '');

            if (in_array($type, ['text', 'url', 'image'], true)) {
                $value = (string) preg_replace('/\s+/u', ' ', $value);
            }

            if ($type === 'image') {
                $value = ltrim($value, '/');
            }

            $values[$field] = $value;
        }

        return $values;
    }

    /**
     * Stores the fields; an empty one is removed, so its default applies
     * again. With $hidden, also the sections hidden from the site.
     * Triggers `settings.saved` (GROUP, before, after) for the audit log.
     *
     * @param array<string, string> $values normalize()d and validated
     * @param list<string>|null     $hidden section keys; null leaves them as they are
     */
    public function save(array $values, ?array $hidden = null): void
    {
        $before = $this->audited();

        if ($hidden !== null) {
            $hidden = array_values(array_intersect(static::hideableSections(), $hidden));

            if ($hidden === []) {
                $this->settings->forget(static::GROUP . '.hidden');
            } else {
                $this->settings->set(static::GROUP . '.hidden', $hidden);
            }
        }

        foreach (array_intersect_key($values, static::FIELDS) as $field => $value) {
            if ($value === '') {
                $this->settings->forget(static::GROUP . '.' . $field);
            } else {
                $this->settings->set(static::GROUP . '.' . $field, $value);
            }
        }

        Events::trigger('settings.saved', static::GROUP, $before, $this->audited());
    }

    /**
     * Rows as one stored line each, the cells joined by ` | `. Empty rows
     * are left out; a field with one column stores the cell as it is.
     * Cells must not contain `|` (rowErrors() refuses them).
     *
     * @param list<list<string>> $rows
     */
    public static function joinRows(array $rows): string
    {
        $lines = [];

        foreach ($rows as $cells) {
            if (implode('', $cells) === '') {
                continue;
            }

            $lines[] = rtrim(implode(self::CELL_SEPARATOR, $cells));
        }

        return implode("\n", $lines);
    }

    /**
     * A stored `lines` value as rows for the form: every non-empty line,
     * with exactly $columns cells. Missing cells are empty; extra ones
     * stay in the last cell, so nothing is lost and saving shows the error.
     *
     * @return list<list<string>>
     */
    public static function splitRows(string $text, int $columns): array
    {
        $rows    = [];
        $columns = max(1, $columns);

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = $columns === 1 ? [$line] : explode('|', $line, $columns);
            $cells = array_map(trim(...), $cells);

            $rows[] = array_pad($cells, $columns, '');
        }

        return $rows;
    }

    /**
     * Rows of a `lines` field as submitted (`field[row][column]`), in the
     * order sent, each with its cells in COLUMNS order: trimmed, whitespace
     * folded, a picture path without its leading slash. Rows of empty
     * cells only are left out.
     *
     * @return array<array-key, list<string>> keyed as submitted
     */
    public static function rowsFromInput(string $field, mixed $input): array
    {
        $columns = static::COLUMNS[$field] ?? [];
        $rows    = [];

        foreach (is_array($input) ? $input : [] as $key => $row) {
            $cells = [];

            foreach ($columns as $column => $type) {
                $value = is_array($row) ? ($row[$column] ?? '') : '';
                $value = trim((string) preg_replace('/\s+/u', ' ', is_scalar($value) ? (string) $value : ''));

                $cells[] = $type === 'image' ? ltrim($value, '/') : $value;
            }

            if (implode('', $cells) !== '') {
                $rows[$key] = $cells;
            }
        }

        return $rows;
    }

    /**
     * Why the rows of a `lines` field cannot be stored, or null: a cell
     * with `|`, a row without its first cell, a picture outside public/,
     * a link that is not https (or a path on the site, for `url`).
     *
     * @param array<array-key, list<string>> $rows
     */
    public static function rowErrors(string $field, array $rows): ?string
    {
        $columns = array_values(static::COLUMNS[$field] ?? []);
        $number  = 0;

        foreach ($rows as $cells) {
            $number++;

            foreach ($cells as $index => $cell) {
                $type = $columns[$index] ?? 'text';

                if (str_contains($cell, '|')) {
                    return lang('Shop.rows.errors.separator', [$number]);
                }

                if ($index === 0 && $cell === '') {
                    return lang('Shop.rows.errors.first', [$number]);
                }

                if ($cell === '') {
                    continue;
                }

                $invalid = match ($type) {
                    'image' => preg_match(self::IMAGE_PATTERN, $cell) !== 1,
                    'url'   => preg_match(self::URL_PATTERN, $cell) !== 1,
                    'https' => ! str_starts_with($cell, 'https://') || preg_match(self::URL_PATTERN, $cell) !== 1,
                    default => false,
                };

                if ($invalid) {
                    return lang('Shop.rows.errors.' . ($type === 'image' ? 'image' : 'url'), [$number]);
                }
            }
        }

        return null;
    }

    /**
     * Lines of a `lines` field split at `|` into trimmed parts; lines with
     * another number of parts are left out.
     *
     * @return list<list<string>>
     */
    public static function splitLines(string $text, int $parts): array
    {
        $rows = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $cells = array_map(trim(...), explode('|', $line));

            if (count($cells) === $parts && $cells[0] !== '') {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    /**
     * The values and the hidden sections, as the audit log compares them.
     *
     * @return array<string, string>
     */
    private function audited(): array
    {
        return [...$this->all(), 'hidden' => implode(', ', $this->hidden())];
    }
}
