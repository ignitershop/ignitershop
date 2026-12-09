<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Services;

use IgniterShop\Admin\Config\AdminSearch;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Core\Libraries\OrderedList;
use Throwable;

/**
 * Runs the admin's global search over the registered providers
 * (AdminSearch::$providers) the user may use, and lists the quick actions
 * (AdminSearch::$actions) the user may open.
 *
 * One failing provider never breaks the search: its error is logged and
 * the other providers still answer.
 *
 * @internal
 */
final readonly class AdminSearchService
{
    public function __construct(private AdminSearch $config)
    {
    }

    /**
     * The query as it is searched: trimmed, inner whitespace collapsed and
     * cut to AdminSearch::$maxLength characters.
     */
    public function normalise(string $query): string
    {
        $query = trim((string) preg_replace('/\s+/u', ' ', $query));

        return mb_substr($query, 0, max(1, $this->config->maxLength));
    }

    public function isSearchable(string $query): bool
    {
        return mb_strlen($query) >= max(1, $this->config->minLength);
    }

    /**
     * Results grouped by their group name, in the order of the providers
     * (their `order`, see OrderedList),
     * each group capped at $perGroup (AdminSearch::$perGroup by default).
     *
     * @param callable(string): bool $can Whether the user holds a permission
     *
     * @return array<string, list<AdminSearchResult>>
     */
    public function search(string $query, callable $can, ?int $perGroup = null): array
    {
        $query = $this->normalise($query);

        if (! $this->isSearchable($query)) {
            return [];
        }

        $limit  = max(1, $perGroup ?? $this->config->perGroup);
        $groups = [];

        foreach (OrderedList::classes($this->config->providers) as $class) {
            $provider = $this->provider($class);

            if (! $provider instanceof AdminSearchProviderInterface || ! $can($provider->permission())) {
                continue;
            }

            try {
                $results = $provider->search($query, $limit);
            } catch (Throwable $e) {
                log_message('error', 'Admin search provider {class} failed: {message}', [
                    'class'   => $class,
                    'message' => $e->getMessage(),
                ]);

                continue;
            }

            foreach ($results as $result) {
                if (count($groups[$result->group] ?? []) < $limit) {
                    $groups[$result->group][] = $result;
                }
            }
        }

        return $groups;
    }

    /**
     * What the palette offers before anything is typed: the sidebar entries
     * the user sees (built by AdminMenuBuilder), then the quick actions.
     *
     * @param list<array{title: string|null, items: list<array{label: string, url: string, icon: string, active: bool}>}> $menu
     * @param callable(string): bool                                                                                      $can  Whether the user holds a permission
     *
     * @return list<array{label: string, url: string, icon: string, section: string}>
     */
    public function quickActions(array $menu, callable $can): array
    {
        $entries = [];

        foreach ($menu as $section) {
            foreach ($section['items'] as $item) {
                $entries[] = ['label' => $item['label'], 'url' => $item['url'], 'icon' => $item['icon'], 'section' => $section['title'] ?? lang('Admin.search.goTo')];
            }
        }

        return [...$entries, ...$this->actions($can)];
    }

    /**
     * Quick actions of the config the user may open: permission held and
     * route defined (an action without its route drops out).
     *
     * @param callable(string): bool $can Whether the user holds a permission
     *
     * @return list<array{label: string, url: string, icon: string, section: string}>
     */
    public function actions(callable $can): array
    {
        $actions = [];

        foreach (OrderedList::items($this->config->actions, 'route') as $action) {
            if (isset($action['permission']) && ! $can($action['permission'])) {
                continue;
            }

            if (route_to($action['route']) === false) {
                continue;
            }

            $actions[] = [
                'label'   => lang($action['label']),
                'url'     => url_to($action['route']) . (isset($action['query']) && $action['query'] !== [] ? '?' . http_build_query($action['query']) : ''),
                'icon'    => $action['icon'],
                'section' => lang('Admin.search.actions'),
            ];
        }

        return $actions;
    }

    private function provider(string $class): ?AdminSearchProviderInterface
    {
        if (! class_exists($class)) {
            log_message('error', 'Admin search provider {class} does not exist.', ['class' => $class]);

            return null;
        }

        $provider = new $class();

        return $provider instanceof AdminSearchProviderInterface ? $provider : null;
    }
}
