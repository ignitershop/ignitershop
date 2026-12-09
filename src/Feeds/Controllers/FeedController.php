<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Feeds\Libraries\FeedGenerator;
use IgniterShop\Feeds\Libraries\FeedRegistry;

/**
 * GET feeds/{id}.xml: the cached feed, regenerated first when it is older
 * than Feeds::$maxAge. The framework controller, not BaseController: a feed
 * needs no helpers, session or layout.
 *
 * An unknown or disabled feed and a missing or wrong token are all a plain
 * 404, so the URL never reveals which feeds exist.
 */
class FeedController extends Controller
{
    public function show(string $id): ResponseInterface
    {
        $registry = new FeedRegistry();

        if (! $registry->isEnabled($id) || ! $registry->allows($id, $this->request->getGet('token'))) {
            throw PageNotFoundException::forPageNotFound();
        }

        $generator = new FeedGenerator(registry: $registry);

        if (! $generator->isFresh($id)) {
            $generator->generate($id);
        }

        $modified = (int) $generator->lastModified($id);
        $since    = strtotime($this->request->getHeaderLine('If-Modified-Since'));

        $this->response
            ->setHeader('Content-Type', $registry->driver($id)->contentType())
            ->setHeader('Last-Modified', gmdate('D, d M Y H:i:s', $modified) . ' GMT');

        if ($since !== false && $since >= $modified) {
            return $this->response->setStatusCode(304)->setBody('');
        }

        return $this->response->setBody((string) file_get_contents($generator->path($id)));
    }
}
