/*
 * consent.js: Google Consent Mode v2 and the measuring tools, by the
 * visitor's choice (IgniterShop\Consent). The server renders the choice and the
 * tool ids into #consent-state on every page; nothing optional loads
 * before consent ("basic" consent mode):
 *
 * - Consent Mode defaults to denied for every optional purpose.
 * - Google tags (GA4, Google Ads) load only with analytics or marketing
 *   consent, the Meta pixel only with marketing consent.
 * - A boosted (htmx) navigation is a page view for the loaded tools.
 * - Without consent, cookies the tools may have set on this domain are
 *   removed (after a withdrawal the page reloads in full, see
 *   ConsentController::save()).
 *
 * No inline scripts: everything runs from this file, so the CSP needs no
 * 'unsafe-inline'.
 */
(() => {
    const GTAG_URL = 'https://www.googletagmanager.com/gtag/js?id=';
    const META_URL = 'https://connect.facebook.net/en_US/fbevents.js';

    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function gtag() {
        // gtag reads the arguments object, not an array
        // eslint-disable-next-line prefer-rest-params
        window.dataLayer.push(arguments);
    };

    let googleLoaded = false;
    let metaLoaded = false;

    window.gtag('consent', 'default', {
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied',
        analytics_storage: 'denied',
        functionality_storage: 'granted',
        security_storage: 'granted',
    });

    const readState = () => {
        const element = document.getElementById('consent-state');

        if (!element) {
            return null;
        }

        try {
            return JSON.parse(element.dataset.consent || 'null');
        } catch {
            return null;
        }
    };

    const loadScript = (src) => {
        const script = document.createElement('script');
        script.async = true;
        script.src = src;
        document.head.appendChild(script);
    };

    const removeCookies = (pattern) => {
        const host = window.location.hostname;
        const domains = ['', host, `.${host}`, `.${host.split('.').slice(-2).join('.')}`];

        document.cookie.split(';').map((part) => part.split('=')[0].trim()).filter((name) => pattern.test(name)).forEach((name) => {
            domains.forEach((domain) => {
                document.cookie = `${name}=; Max-Age=0; path=/${domain ? `; domain=${domain}` : ''}`;
            });
        });
    };

    const loadMeta = (pixelId) => {
        // The official pixel stub, without the inline snippet
        if (!window.fbq) {
            const fbq = function fbq() {
                // eslint-disable-next-line prefer-rest-params
                fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments);
            };
            fbq.push = fbq;
            fbq.loaded = true;
            fbq.version = '2.0';
            fbq.queue = [];
            window.fbq = fbq;
            window._fbq = fbq;
            loadScript(META_URL);
        }

        window.fbq('init', pixelId);
        window.fbq('track', 'PageView');
    };

    const apply = () => {
        const state = readState();

        if (!state) {
            return;
        }

        const googleIds = [...(state.ga || []), ...(state.ads ? [state.ads] : [])];

        window.gtag('consent', 'update', {
            analytics_storage: state.analytics ? 'granted' : 'denied',
            ad_storage: state.marketing ? 'granted' : 'denied',
            ad_user_data: state.marketing ? 'granted' : 'denied',
            ad_personalization: state.marketing ? 'granted' : 'denied',
        });

        const wantsGoogle = googleIds.length > 0 && (state.analytics || state.marketing);

        if (wantsGoogle && !googleLoaded) {
            googleLoaded = true;
            loadScript(GTAG_URL + encodeURIComponent(googleIds[0]));
            window.gtag('js', new Date());
            (state.analytics ? state.ga || [] : []).forEach((id) => window.gtag('config', id));

            if (state.marketing && state.ads) {
                window.gtag('config', state.ads);
            }
        }

        if (state.meta && state.marketing && !metaLoaded) {
            metaLoaded = true;
            loadMeta(state.meta);
        } else if (metaLoaded && window.fbq) {
            window.fbq('consent', state.marketing ? 'grant' : 'revoke');
        }

        if (!state.analytics) {
            removeCookies(/^(_ga|_gid|_gat)/);
        }

        if (!state.marketing) {
            removeCookies(/^(_gcl_|_fbp|_fbc)/);
        }
    };

    const pageView = () => {
        const state = readState();

        if (googleLoaded && state && state.analytics) {
            window.gtag('event', 'page_view', { page_location: window.location.href, page_title: document.title });
        }

        if (metaLoaded && state && state.marketing && window.fbq) {
            window.fbq('track', 'PageView');
        }
    };

    // The banner is fixed to the bottom over the floating menu button of phones:
    // its height goes to --consent-banner-h, which lifts the button above it
    // (storefront.css). The property is removed when there is nothing to
    // measure, so the stylesheet's estimate applies (no banner: no lift)
    let bannerObserver = null;

    const trackBanner = () => {
        const root = document.documentElement;
        const banner = document.querySelector('[data-consent-banner]');

        if (bannerObserver) {
            bannerObserver.disconnect();
            bannerObserver = null;
        }

        if (!banner || typeof ResizeObserver === 'undefined') {
            root.style.removeProperty('--consent-banner-h');

            return;
        }

        let last = null;

        bannerObserver = new ResizeObserver((entries) => {
            const height = Math.round(entries[0]?.borderBoxSize?.[0]?.blockSize ?? banner.offsetHeight);

            if (height !== last) {
                last = height;
                root.style.setProperty('--consent-banner-h', `${height}px`);
            }
        });
        bannerObserver.observe(banner);
    };

    document.addEventListener('DOMContentLoaded', apply);
    document.addEventListener('DOMContentLoaded', trackBanner);
    // A boosted navigation brings a new #consent-state with the body
    document.addEventListener('htmx:afterSettle', (event) => {
        if (event.target === document.body) {
            apply();
            trackBanner();
        }
    });
    document.addEventListener('htmx:pushedIntoHistory', pageView);
})();
