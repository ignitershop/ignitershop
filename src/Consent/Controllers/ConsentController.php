<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Consent\Libraries\ConsentCookie;
use IgniterShop\Consent\Libraries\Tools;
use IgniterShop\Consent\Services\ConsentService;
use IgniterShop\Core\Controllers\BaseController;

/**
 * The cookie settings page (also the way to change or withdraw consent,
 * linked from the footer) and the answer to the banner.
 */
class ConsentController extends BaseController
{
    public function edit(): string
    {
        $choice = (new ConsentService())->current($this->request);
        $tools  = new Tools();

        return view('IgniterShop\Consent\Views\Shop\settings', [
            'choice' => $choice,
            'offer'  => $tools->offer(),
            'tools'  => [
                'analytics' => $tools->ga4Ids() !== [],
                'ads'       => $tools->googleAdsId() !== null,
                'meta'      => $tools->metaPixelId() !== null,
                'umami'     => $tools->umami() !== null,
            ],
        ]);
    }

    /**
     * POST cookies: `choice` is all, none or custom (with the analytics and
     * marketing boxes, for the categories on offer). The page then reloads
     * in full, so the tools load or stop with the new answer.
     */
    public function save(): RedirectResponse|ResponseInterface
    {
        $choice     = (string) $this->request->getPost('choice');
        $categories = array_keys((new Tools())->offer());

        // Nothing optional is used, so there is nothing to record
        if ($categories === []) {
            return redirect()->to($this->back());
        }

        // Only a category the shop asks about can be granted, so "accept all"
        // never covers a tool the visitor was not told about
        $analytics = in_array('analytics', $categories, true) && ($choice === 'all' || ($choice === 'custom' && $this->request->getPost('analytics') === '1'));
        $marketing = in_array('marketing', $categories, true) && ($choice === 'all' || ($choice === 'custom' && $this->request->getPost('marketing') === '1'));

        $cookie   = new ConsentCookie();
        $recorded = (new ConsentService())->record($cookie->read($this->request), $analytics, $marketing);
        $back     = $this->back();

        if ($this->request->getHeaderLine('HX-Request') === 'true') {
            $cookie->write($this->response, $recorded);

            return $this->response->setHeader('HX-Redirect', $back)->setBody('');
        }

        $redirect = redirect()->to($back)->with('message', lang('Consent.saved'));
        $cookie->write($redirect, $recorded);

        return $redirect;
    }

    /**
     * Where the visitor was: a path of this site from the form, else the
     * home page. Never another origin.
     */
    private function back(): string
    {
        $path = (string) $this->request->getPost('back');

        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\') ? site_url(ltrim($path, '/')) : site_url('/');
    }
}
