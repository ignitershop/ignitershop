<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Controllers;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Config\AdminSearch;
use IgniterShop\Admin\Services\AdminSearchService;
use IgniterShop\Core\Controllers\BaseController;

/**
 * The admin's global search. The command palette asks with htmx and gets
 * the grouped results only; any other request (no JavaScript, a boosted
 * link, a bookmark) gets the full results page.
 */
class SearchController extends BaseController
{
    public function index(): string
    {
        $config  = config(AdminSearch::class);
        $service = new AdminSearchService($config);
        $q       = $this->request->getGet('q');
        $query   = $service->normalise(is_string($q) ? $q : '');
        $user    = auth()->user();
        $partial = $this->wantsFragment();
        $groups  = $user instanceof User ? $service->search($query, $user->can(...), $partial ? $config->perGroup : $config->perGroupPage) : [];
        $data    = [
            'query'      => $query,
            'groups'     => $groups,
            'searchable' => $service->isSearchable($query),
            'minLength'  => $config->minLength,
        ];

        return view($partial ? 'IgniterShop\Admin\Views\Admin\search\_results' : 'IgniterShop\Admin\Views\Admin\search\index', $data);
    }
}
