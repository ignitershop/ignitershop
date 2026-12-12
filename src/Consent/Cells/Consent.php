<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Cells;

use IgniterShop\Consent\Libraries\Tools;
use IgniterShop\Consent\Services\ConsentService;

/**
 * What the shop layout renders for consent, registered in
 * Core's ShopLayout from the Consent Registrar.
 *
 * - head(): Umami, which needs no consent (cookieless). In the head, so a
 *   boosted navigation keeps it.
 * - body(): the visitor's choice and the tool ids for consent.js, and the
 *   banner while there is no valid choice. In the body, so a boosted
 *   navigation brings the current state.
 *
 * @internal
 */
final class Consent
{
    public function head(): string
    {
        $umami = (new Tools())->umami();

        if ($umami === null) {
            return '';
        }

        return '<script defer src="' . esc($umami['src'], 'attr') . '" data-website-id="' . esc($umami['websiteId'], 'attr') . '"></script>';
    }

    public function body(): string
    {
        $request = service('request');
        $tools   = new Tools();
        $choice  = (new ConsentService())->current($request);
        $offer   = $tools->offer();
        // Never grant a category with no tool on offer, whatever an old choice says
        $state = [
            'decided'   => $choice !== null,
            'analytics' => $choice !== null && $choice->analytics && isset($offer['analytics']),
            'marketing' => $choice !== null && $choice->marketing && isset($offer['marketing']),
            'ga'        => $tools->ga4Ids(),
            'ads'       => $tools->googleAdsId(),
            'meta'      => $tools->metaPixelId(),
        ];

        return view('IgniterShop\Consent\Views\Shop\_body', [
            'state'      => $state,
            'offer'      => $offer,
            'intro'      => self::intro($offer),
            'showBanner' => $choice === null && $tools->needsConsent() && ! url_is('cookies'),
            'back'       => self::back(),
        ], ['saveData' => false]);
    }

    /**
     * The banner's short text: strictly necessary cookies, then only the
     * categories and tools that are set.
     *
     * @param array<string, string> $offer
     */
    private static function intro(array $offer): string
    {
        return match (array_keys($offer)) {
            ['analytics', 'marketing'] => lang('Consent.banner.textBoth', [$offer['analytics'], $offer['marketing']]),
            ['analytics']              => lang('Consent.banner.textAnalytics', [$offer['analytics']]),
            ['marketing']              => lang('Consent.banner.textMarketing', [$offer['marketing']]),
            default                    => '',
        };
    }

    /**
     * The current path with its query, for the form to come back to.
     */
    private static function back(): string
    {
        $query = service('request')->getUri()->getQuery();

        return '/' . ltrim(uri_string(), '/') . ($query === '' ? '' : '?' . $query);
    }
}
