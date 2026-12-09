<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Feeds\Data\FeedRun;
use IgniterShop\Feeds\Libraries\FeedGenerator;
use IgniterShop\Feeds\Libraries\FeedRegistry;
use Throwable;

/**
 * Marketing › Product feeds: each configured feed with its URL, the last
 * generation and what it skipped, and a button to regenerate it now.
 * Feeds are switched on and off in config (.env), not here.
 */
class FeedsController extends BaseController
{
    public function index(): string
    {
        $registry  = new FeedRegistry();
        $generator = new FeedGenerator(registry: $registry);

        return view('IgniterShop\Feeds\Views\Admin\index', [
            'feeds' => array_map(fn (string $id): array => $this->feed($id, $registry, $generator), $registry->ids()),
        ]);
    }

    /**
     * POST admin/feeds/{id}/regenerate. htmx gets the refreshed row and a
     * toast, a plain form a redirect with a flash message.
     */
    public function regenerate(string $id): RedirectResponse|string
    {
        $registry = new FeedRegistry();

        if (! $registry->isEnabled($id)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $generator = new FeedGenerator(registry: $registry);

        try {
            $run     = $generator->generate($id);
            $type    = 'success';
            $message = lang('Feeds.admin.regenerated', [$registry->driver($id)->name(), $run->items]);
        } catch (Throwable $e) {
            log_message('error', 'Feed {id} failed: {message}', ['id' => $id, 'message' => $e->getMessage()]);
            $type    = 'danger';
            $message = lang('Feeds.admin.failed', [$registry->driver($id)->name()]);
        }

        if (! $this->wantsFragment()) {
            return redirect()->to(url_to('admin-feeds'))->with($type === 'success' ? 'message' : 'error', $message);
        }

        return view('IgniterShop\Feeds\Views\Admin\_feed', ['feed' => $this->feed($id, $registry, $generator)])
            . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $type, 'message' => $message]);
    }

    /**
     * @return array{id: string, name: string, enabled: bool, url: string, protected: bool, run: FeedRun|null}
     */
    private function feed(string $id, FeedRegistry $registry, FeedGenerator $generator): array
    {
        return [
            'id'        => $id,
            'name'      => $registry->driver($id)->name(),
            'enabled'   => $registry->isEnabled($id),
            'url'       => $registry->url($id),
            'protected' => $registry->token($id) !== '',
            'run'       => $generator->lastRun($id),
        ];
    }
}
