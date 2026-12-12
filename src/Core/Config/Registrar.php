<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Session\Handlers\DatabaseHandler;
use IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface;
use IgniterShop\Core\Filters\AuthThrottle;
use IgniterShop\Core\Filters\BoostBoundary;
use IgniterShop\Core\Filters\DebugToolbar;
use IgniterShop\Core\Filters\ForcePasswordReset;
use IgniterShop\Core\Filters\NoIndex;
use IgniterShop\Core\Filters\PermissionsPolicy;
use IgniterShop\Core\Filters\PostFormHoneypot;
use IgniterShop\Core\Filters\SameOriginRequest;
use IgniterShop\Core\Filters\StaffAccountRedirect;
use IgniterShop\Core\Filters\StaffCheckoutBlock;
use IgniterShop\Core\Filters\UrlLocale;
use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Core\Libraries\ShopLocales;
use ReflectionClass;

/**
 * The platform's overrides of the framework's default config files: security
 * (CSRF, CSP, honeypot, secure cookies), the global and path filters,
 * database sessions, mail defaults and the error pages. Discovered by
 * CodeIgniter like any registrar.
 *
 * The installation's own app/Config/Registrar.php adds what is specific to
 * the shop (locale, timezone). The starter files in app/Config stay
 * untouched so framework upgrades can replace them as they are. Arrays are
 * merged with array_merge(): a string key returned here (e.g.
 * `globals.before`) replaces that key as a whole, while a list is appended
 * to the default list.
 *
 * A few plain defaults are the shop's to change from that Registrar: the
 * keys in SHOP_MAY_CHANGE are left out here when the installation's
 * Registrar returns them (see withoutShopKeys()). Everything else, security above
 * all, stays the platform's.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The keys an installation's Registrar may change, by config class.
     * Each is a plain default with no bearing on security: the error pages,
     * where the database sessions are stored and the mail defaults.
     *
     * @var array<string, list<string>>
     */
    public const array SHOP_MAY_CHANGE = [
        'Exceptions' => ['errorViewPath'],
        'Session'    => ['savePath'],
        'Email'      => ['mailType', 'fromEmail', 'protocol', 'SMTPHost', 'SMTPPort', 'SMTPKeepAlive', 'SMTPCrypto'],
    ];

    /**
     * `forceGlobalSecureRequests` makes the required `forcehttps` filter
     * redirect to HTTPS and send HSTS in production. `CSPEnabled` sends the
     * Content-Security-Policy below in every environment.
     *
     * Behind the TLS-terminating proxy the app only sees plain HTTP, so the
     * proxy must be trusted (`app.proxyIPs`) for X-Forwarded-Proto to count,
     * or `forcehttps` would redirect forever. Both lists are comma-separated
     * `.env` values (the container writes them, see docs/deployment.md),
     * because CodeIgniter cannot set an array from `.env`.
     *
     * @return array<string, mixed>
     */
    public static function App(): array
    {
        return [
            'indexPage'                 => '',
            'forceGlobalSecureRequests' => ENVIRONMENT === 'production',
            'CSPEnabled'                => true,
            'allowedHostnames'          => self::envList('app.allowedHostnames'),
            'proxyIPs'                  => array_fill_keys(self::envList('app.proxyIPs'), 'X-Forwarded-For'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                // Honeypot only in POST forms, not in GET search forms
                'honeypot'           => PostFormHoneypot::class,
                'permissions-policy' => PermissionsPolicy::class,
                // Full page load where hx-boost cannot swap the body (see the class)
                'boost-boundary' => BoostBoundary::class,
                // Shield's force-reset, tolerant of users without a password identity
                'password-reset' => ForcePasswordReset::class,
                // The request language from a `/en/…` URL prefix (ShopLocales)
                'url-locale' => UrlLocale::class,
                // The framework's toolbar, with an empty body for redirects (see the class)
                'toolbar' => DebugToolbar::class,
                // Shield's auth-rates, counting an IPv6 client by its /64 (see the class)
                'auth-throttle' => AuthThrottle::class,
                // Refuses GET actions started from another site (see the class)
                'same-origin' => SameOriginRequest::class,
                // X-Robots-Tag noindex on private pages (see PrivatePaths)
                'noindex' => NoIndex::class,
                // Staff have no customer account: account* leads to their admin profile
                'staff-account' => StaffAccountRedirect::class,
                // Staff do not buy from their staff account: checkout* leads back to the cart
                'staff-checkout' => StaffCheckoutBlock::class,
            ],
            'globals' => [
                // A storefront has forms everywhere, so CSRF is global rather
                // than per route. Webhooks get an `except` entry and verify
                // the sender themselves (a signature over the body; payment
                // gateway notifications through the payment driver). Cart
                // reminder and wishlist offer one-click unsubscribe is POSTed
                // by mail clients and checks its signed URL instead.
                'before' => [
                    // First, so everything after it speaks the page's language
                    'url-locale',
                    // Session-based CSRF starts a session (a ci_sessions row and a
                    // cookie) on every request. Probes, crawler files (sitemap, feeds) and
                    // public file downloads have no forms and must not touch the
                    // session or the database. The list is a config of its own, so
                    // a domain or package can add its webhook (see CsrfExempt).
                    'csrf' => ['except' => config(CsrfExempt::class)->paths],
                    'honeypot',
                    'invalidchars',
                ],
                'after' => [
                    'honeypot',
                    'secureheaders',
                    'permissions-policy',
                    'noindex',
                    'boost-boundary',
                ],
            ],
            'filters' => [
                // Rate limit for login, registration and magic links (Shield's auth-rates per client)
                'auth-throttle' => [
                    'before' => ['login*', 'register', 'auth/*'],
                ],
                'session' => [
                    'before' => ['admin*', ...self::localised('account*')],
                ],
                'permission:admin.access' => [
                    'before' => ['admin*'],
                ],
                // After session: staff invited or flagged for a reset are sent
                // to password/set (outside these paths, so it cannot loop)
                'password-reset' => [
                    'before' => ['admin*', ...self::localised('account*')],
                ],
                'staff-account' => [
                    'before' => self::localised('account*'),
                ],
                'staff-checkout' => [
                    'before' => self::localised('checkout*'),
                ],
            ],
        ];
    }

    /**
     * A strict Content-Security-Policy: everything from the shop's own
     * origin, no inline scripts or styles, no plugins, no framing.
     *
     * - Front-end libraries are self-hosted (no CDN), so 'self' covers them.
     * - `data:` images are the SVG icons inside Tabler's CSS.
     * - No nonces in production. The development debug toolbar and Kint
     *   ask the framework for nonces themselves (`autoNonce`), which adds
     *   them to script-src and style-src on those pages only.
     * - The -elem/-attr directives of the starter config are dropped so
     *   script-src and style-src alone decide (an empty list sends nothing),
     *   except style-src-attr in development: it allows 'unsafe-inline' for
     *   the style attributes of the admin pages under the debug toolbar
     *   (styleSrcAttr()). A nonce cannot cover attributes.
     * - frame-ancestors repeats the X-Frame-Options of secureheaders for
     *   browsers that only read one of them.
     * - Domains add third-party origins through the providers registered
     *   in ContentSecurity::$sourceProviders, e.g. the pickup point pickers
     *   of the registered carriers (a map widget's script and iframe) and
     *   the measuring tools set in Marketing › Cookies and measuring (they
     *   load only after consent, which consent.js decides). Global,
     *   because a boosted navigation into the checkout keeps the policy of
     *   the first page.
     *
     * @return array<string, mixed>
     */
    public static function ContentSecurityPolicy(): array
    {
        $sources = self::contentSecuritySources();
        $with    = static fn (string $directive, array $base): array => array_values(array_unique([...$base, ...($sources[$directive] ?? [])]));

        return [
            'defaultSrc'    => 'self',
            'scriptSrc'     => $with('scriptSrc', ['self']),
            'scriptSrcElem' => [],
            'scriptSrcAttr' => [],
            'styleSrc'      => 'self',
            'styleSrcElem'  => [],
            'styleSrcAttr'  => self::styleSrcAttr(ENVIRONMENT),
            // blob: previews of images chosen for upload, before they are sent
            'imageSrc'   => $with('imageSrc', ['self', 'data:', 'blob:']),
            'fontSrc'    => 'self',
            'connectSrc' => $with('connectSrc', ['self']),
            'childSrc'   => [],
            // 'self': PDF previews of stored files in the viewer (IgniterShop\Media)
            'frameSrc' => $with('frameSrc', ['self']),
            // A plain (non-htmx) form that starts an online payment is
            // redirected to the gateway, which form-action also governs; the
            // gateway drivers add their pages (IgniterShop\Payments).
            'formAction'              => $with('formAction', ['self']),
            'frameAncestors'          => 'none',
            'baseURI'                 => 'self',
            'objectSrc'               => 'none',
            'upgradeInsecureRequests' => ENVIRONMENT === 'production',
        ];
    }

    /**
     * style-src-attr for an environment. Only development allows inline
     * style attributes, which the debug toolbar's markup carries and which
     * a nonce cannot cover; production and testing send no such directive.
     *
     * @return list<string>
     */
    public static function styleSrcAttr(string $environment): array
    {
        return $environment === 'development' ? ['unsafe-inline'] : [];
    }

    /**
     * The error pages are the platform's (themed, translated), not the
     * framework's starter views.
     *
     * @return array<string, mixed>
     */
    public static function Exceptions(): array
    {
        return self::shopWins('Exceptions', [
            'errorViewPath' => dirname(__DIR__) . '/Views/errors',
        ]);
    }

    /**
     * The honeypot container is hidden by the `hidden` attribute rather
     * than an inline style, which the CSP would block (PostFormHoneypot).
     *
     * @return array<string, mixed>
     */
    public static function Honeypot(): array
    {
        return [
            'container' => '<div hidden>{template}</div>',
        ];
    }

    /**
     * Sessions live in the database (ci_sessions), so they survive container
     * restarts and can be shared by more than one app container.
     *
     * @return array<string, mixed>
     */
    public static function Session(): array
    {
        return self::shopWins('Session', [
            'driver'   => DatabaseHandler::class,
            'savePath' => 'ci_sessions',
        ]);
    }

    /**
     * HTML e-mails everywhere. In development only, SMTP to a mail catcher on
     * localhost:2525 (Mailpit, MailHog) and a placeholder sender. Every other
     * environment sets email.* in .env or picks a provider in the admin
     * (IgniterShop\Mail). No sender name here: an empty one falls back to the
     * shop name (IgniterShop\Shop\Config\Shop::$name).
     *
     * @return array<string, mixed>
     */
    public static function Email(): array
    {
        $email = ['mailType' => 'html'];

        if (ENVIRONMENT === 'development') {
            $email += [
                'fromEmail'     => 'shop@example.test',
                'protocol'      => 'smtp',
                'SMTPHost'      => 'localhost',
                'SMTPPort'      => 2525,
                'SMTPKeepAlive' => true,
                'SMTPCrypto'    => '',
            ];
        }

        return self::shopWins('Email', $email);
    }

    /**
     * Session and CSRF cookies only travel over HTTPS in production.
     *
     * @return array<string, mixed>
     */
    public static function Cookie(): array
    {
        return [
            'secure' => ENVIRONMENT === 'production',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function Security(): array
    {
        return [
            'csrfProtection' => 'session',
        ];
    }

    /**
     * The platform's values for a config class without the keys the
     * installation's Registrar sets itself, when SHOP_MAY_CHANGE lists them.
     * CodeIgniter applies the application's Registrar first and this one
     * after it, so a value left out here is the one the shop set.
     *
     * @param array<string, mixed> $platform
     *
     * @return array<string, mixed>
     */
    private static function shopWins(string $config, array $platform): array
    {
        return self::withoutShopKeys($config, $platform, self::shopRegistrars());
    }

    /**
     * The Registrars CodeIgniter applies (BaseConfig::$registrars) that live
     * under the application's own directory: the installation's
     * `app/Config/Registrar.php`, whichever namespace its autoloading gives
     * it. Nothing is autoloaded: a class is only looked at once it is an
     * object CodeIgniter has built.
     *
     * @return list<class-string>
     */
    private static function shopRegistrars(): array
    {
        $app = realpath(APPPATH);

        if ($app === false) {
            return [];
        }

        $classes = [];

        foreach (BaseConfig::$registrars as $registrar) {
            if (! is_object($registrar) || $registrar instanceof self) {
                continue;
            }

            $file = (new ReflectionClass($registrar))->getFileName();
            $file = $file === false ? false : realpath($file);

            if ($file !== false && str_starts_with($file, $app . DIRECTORY_SEPARATOR)) {
                $classes[] = $registrar::class;
            }
        }

        return $classes;
    }

    /**
     * @internal
     *
     * @param array<string, mixed> $platform
     * @param list<string>         $shopRegistrars class names, the ones that are loaded and have a method for $config count (nothing is autoloaded)
     *
     * @return array<string, mixed>
     */
    public static function withoutShopKeys(string $config, array $platform, array $shopRegistrars): array
    {
        if (! array_key_exists($config, self::SHOP_MAY_CHANGE)) {
            return $platform;
        }

        $mayChange = self::SHOP_MAY_CHANGE[$config];

        foreach ($shopRegistrars as $class) {
            if (! class_exists($class, false) || ! method_exists($class, $config)) {
                continue;
            }

            $shop = $class::$config();

            if (! is_array($shop)) {
                continue;
            }

            foreach (array_keys($shop) as $key) {
                if (in_array($key, $mayChange, true)) {
                    unset($platform[$key]);
                }
            }
        }

        return $platform;
    }

    /**
     * The origins of the registered providers by directive, in provider
     * order (ContentSecurity::$sourceProviders).
     *
     * @return array<string, list<string>>
     */
    private static function contentSecuritySources(): array
    {
        $sources = [];

        foreach (OrderedList::classes(config(ContentSecurity::class)->sourceProviders) as $class) {
            $provider = class_exists($class) ? new $class() : null;

            if (! $provider instanceof ContentSecurityPolicyProviderInterface) {
                continue;
            }

            foreach ($provider->contentSecurityPolicy() as $directive => $origins) {
                $sources[$directive] = [...$sources[$directive] ?? [], ...$origins];
            }
        }

        return $sources;
    }

    /**
     * A path pattern and the same under every language prefix
     * (`account*`, `en/account*`), so a filter guarding a storefront path
     * also guards its translated URLs (LocalisedRoutes).
     *
     * @return list<string>
     */
    private static function localised(string $pattern): array
    {
        return [$pattern, ...array_map(static fn (string $locale): string => $locale . '/' . $pattern, ShopLocales::prefixed())];
    }

    /**
     * A comma-separated `.env` value as a list, without blanks.
     *
     * @return list<string>
     */
    private static function envList(string $key): array
    {
        $value = env($key);

        if (! is_string($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            static fn (string $item): bool => $item !== '',
        ));
    }
}
