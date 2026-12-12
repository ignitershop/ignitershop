<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Shop\Libraries\CategoryUrl;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\MenuItem;
use JsonException;

/**
 * The storefront header menu, set in Settings › Menu and stored as JSON in
 * `Shop.menu`. Each entry has a label, a link (https or a path on the
 * site), a side (left of the logo or right, before the account) and can
 * open the top categories as a panel. Without entries the header lists
 * the top categories with their subcategories.
 *
 * @internal
 */
final readonly class MenuSettings
{
    /**
     * Rows offered in the admin form.
     */
    public const int ROWS = 8;

    public const int LABEL_LENGTH = 40;

    private Settings $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? service('settings');
    }

    /**
     * The stored entries.
     *
     * @return list<array{label: string, url: string, side: string, categories: bool}>
     */
    public function entries(): array
    {
        $raw = $this->settings->get('Shop.menu');

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        try {
            $data = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($data) ? $this->normalize($data) : [];
    }

    /**
     * Submitted rows, trimmed; rows without a label are dropped, an unknown
     * side becomes left.
     *
     * @param array<array-key, mixed> $rows
     *
     * @return list<array{label: string, url: string, side: string, categories: bool}>
     */
    public function normalize(array $rows): array
    {
        $entries = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $label = trim((string) preg_replace('/\s+/u', ' ', is_scalar($row['label'] ?? null) ? (string) $row['label'] : ''));

            if ($label === '') {
                continue;
            }

            $entries[] = [
                'label'      => $label,
                'url'        => trim(is_scalar($row['url'] ?? null) ? (string) $row['url'] : ''),
                'side'       => ($row['side'] ?? '') === MenuItem::RIGHT ? MenuItem::RIGHT : MenuItem::LEFT,
                'categories' => in_array($row['categories'] ?? false, [true, '1', 1], true),
            ];
        }

        return $entries;
    }

    /**
     * Errors by row index and field: a label too long, a link that is
     * neither https nor a path, an entry with neither a link nor categories.
     *
     * @param list<array{label: string, url: string, side: string, categories: bool}> $entries
     *
     * @return array<string, string> "items.0.url" => message
     */
    public function validate(array $entries): array
    {
        $errors = [];

        foreach ($entries as $index => $entry) {
            if (mb_strlen($entry['label']) > self::LABEL_LENGTH) {
                $errors['items.' . $index . '.label'] = lang('Shop.menuAdmin.labelTooLong', [self::LABEL_LENGTH]);
            }

            if ($entry['url'] !== '' && (mb_strlen($entry['url']) > 255 || preg_match(HomeSettings::URL_PATTERN, $entry['url']) !== 1)) {
                $errors['items.' . $index . '.url'] = lang('Shop.homeAdmin.invalidUrl');
            } elseif ($entry['url'] === '' && ! $entry['categories']) {
                $errors['items.' . $index . '.url'] = lang('Shop.menuAdmin.urlRequired');
            }
        }

        return $errors;
    }

    /**
     * Stores the entries; none removes the setting, so the header lists
     * the categories again. Triggers `settings.saved` for the audit log.
     *
     * @param list<array{label: string, url: string, side: string, categories: bool}> $entries validated
     */
    public function save(array $entries): void
    {
        $before = ['menu' => (string) json_encode($this->entries(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];

        if ($entries === []) {
            $this->settings->forget('Shop.menu');
        } else {
            $this->settings->set('Shop.menu', json_encode($entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        Events::trigger('settings.saved', 'Menu', $before, ['menu' => (string) json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    /**
     * The header menu: the stored entries, else the top categories with
     * their subcategories.
     *
     * An entry is `current` on its own page and `active` on its own page
     * and on every page of a category below it ($trail), so a parent of
     * the category being shown is marked too, also when the category
     * lies deeper than the panel lists.
     *
     * @param list<array{category: CategoryView, children: list<CategoryView>}> $navigation StorefrontCatalog::navigation()
     * @param list<int>                                                         $trail      the ids of the category being shown and those above it, top first (StorefrontCatalog::categoryTrailIds()); none outside the catalog
     *
     * @return list<MenuItem>
     */
    public function items(array $navigation, string $current, array $trail = []): array
    {
        $entries = $this->entries();
        $inTrail = static fn (int $id): bool => in_array($id, $trail, true);

        if ($entries === []) {
            return array_map(static function (array $item) use ($current, $inTrail): MenuItem {
                $url      = CategoryUrl::for($item['category']);
                $children = array_map(static function (CategoryView $child) use ($current, $inTrail): array {
                    $childUrl = CategoryUrl::for($child);

                    return ['label' => $child->name, 'url' => $childUrl, 'current' => $childUrl === $current, 'active' => $inTrail($child->id)];
                }, $item['children']);

                return new MenuItem($item['category']->name, $url, $url === $current, $children, MenuItem::LEFT, $children === [] ? null : lang('Shop.nav.allIn', [$item['category']->name]), $inTrail($item['category']->id));
            }, $navigation);
        }

        $categories = array_map(static function (array $item) use ($current, $inTrail): array {
            $url = CategoryUrl::for($item['category']);

            return ['label' => $item['category']->name, 'url' => $url, 'current' => $url === $current, 'active' => $inTrail($item['category']->id)];
        }, $navigation);

        // Slug to id of the categories in the navigation (a slug is unique per locale)
        $categoryIds = [];

        foreach ($navigation as $item) {
            foreach ([$item['category'], ...$item['children']] as $category) {
                $categoryIds[$category->slug] = $category->id;
            }
        }

        return array_map(static function (array $entry) use ($categories, $categoryIds, $current, $inTrail): MenuItem {
            $url    = $entry['url'] === '' ? null : (str_starts_with($entry['url'], '/') ? site_url(ltrim($entry['url'], '/')) : $entry['url']);
            $isPage = $url !== null && rtrim($url, '/') === rtrim($current, '/');
            $listed = $entry['categories'] && array_filter($categories, static fn (array $category): bool => $category['active']) !== [];
            $ownId  = $url === null ? null : self::categoryIdOf($url, $categoryIds);

            return new MenuItem(
                $entry['label'],
                $url,
                $isPage,
                $entry['categories'] ? $categories : [],
                $entry['side'],
                $entry['categories'] && $url !== null ? lang('Shop.nav.allIn', [$entry['label']]) : null,
                $isPage || $listed || ($ownId !== null && $inTrail($ownId)),
            );
        }, $entries);
    }

    /**
     * The category a link points to: the last segment of its /c/… path
     * (flat or nested, without query or fragment) as a slug of the
     * navigation. Null for any other link.
     *
     * @param array<string, int> $categoryIds slug => id
     */
    private static function categoryIdOf(string $url, array $categoryIds): ?int
    {
        $parts = parse_url($url);
        $host  = parse_url(site_url('/'), PHP_URL_HOST);

        if ($parts === false || (isset($parts['host']) && $parts['host'] !== $host)) {
            return null;
        }

        if (preg_match('#/c/(.+)$#', rtrim($parts['path'] ?? '', '/'), $m) !== 1) {
            return null;
        }

        $segments = explode('/', $m[1]);

        return $categoryIds[rawurldecode(end($segments))] ?? null;
    }
}
