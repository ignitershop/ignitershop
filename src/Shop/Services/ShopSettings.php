<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Shop\Libraries\ShareImage;

/**
 * The shop's identity, set in Settings › Shop and stored by
 * codeigniter4/settings under `Shop` (IgniterShop\Shop\Config\Shop holds the
 * defaults, which .env can override). Everything else reads single values
 * with setting('Shop.name').
 *
 * @internal
 */
final readonly class ShopSettings
{
    /**
     * @var list<string>
     */
    public const array FIELDS = ['name', 'description', 'homeTitle', 'returnDays', 'logo', 'shareImage', 'deliveryNote'];

    /**
     * Fields a form may leave out; they are then kept as they are.
     *
     * @var list<string>
     */
    private const array OPTIONAL = ['homeTitle', 'returnDays'];

    /**
     * A share image path: a PNG, WebP or JPEG under public/, never outside it
     * (not SVG: share networks do not show it).
     */
    public const string SHARE_IMAGE_PATTERN = '/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|webp|jpe?g)\z/i';

    /**
     * Validation rules of each field, without labels (also what
     * catalog:import checks an imported value against). The logo is a
     * picture under public/, never outside it.
     *
     * @var array<string, string>
     */
    public const array RULES = [
        'name'         => 'required|max_length[100]',
        'description'  => 'permit_empty|max_length[300]',
        'homeTitle'    => 'permit_empty|max_length[120]',
        'returnDays'   => 'permit_empty|is_natural_no_zero|less_than_equal_to[365]',
        'deliveryNote' => 'permit_empty|max_length[300]',
        'logo'         => 'permit_empty|max_length[255]|regex_match[/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|svg|webp|jpe?g)\z/i]',
        'shareImage'   => 'permit_empty|max_length[255]|regex_match[' . self::SHARE_IMAGE_PATTERN . ']',
    ];

    /**
     * The admin's own logo (IgniterShop\Admin\Config\Admin::$logo), set on
     * the same form as `adminLogo`.
     */
    public const string ADMIN_LOGO = 'Admin.logo';

    /**
     * The admin's logo for the dark theme (Admin::$logoDark), optional; the
     * sidebar falls back to the main logo when it is empty.
     */
    public const string ADMIN_LOGO_DARK = 'Admin.logoDark';

    /**
     * The form fields stored under `Admin`, with their setting keys.
     *
     * @var array<string, string>
     */
    private const array ADMIN_FIELDS = ['adminLogo' => self::ADMIN_LOGO, 'adminLogoDark' => self::ADMIN_LOGO_DARK];

    /**
     * Cache key of the shop name for pages that must not query the
     * database (the error pages).
     */
    public const string CACHE_KEY = 'shop_name';

    /**
     * Cache key of the shop logo (a path under public/, empty for none) for
     * the same pages.
     */
    public const string LOGO_CACHE_KEY = 'shop_logo';

    private Settings $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? service('settings');
    }

    /**
     * Every field with its stored value or its default.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $value          = $this->settings->get('Shop.' . $field);
            $values[$field] = is_scalar($value) ? (string) $value : '';
        }

        foreach (self::ADMIN_FIELDS as $field => $key) {
            $value          = $this->settings->get($key);
            $values[$field] = is_scalar($value) ? (string) $value : '';
        }

        return $values;
    }

    /**
     * Days a customer may return goods: Settings › Shop, else
     * `Shop::$returnDays` (`.env`). 0 means no return policy is announced.
     */
    public static function returnDays(): int
    {
        $stored = setting('Shop.returnDays');

        if (is_int($stored) && $stored > 0) {
            return $stored;
        }

        if (is_string($stored) && ctype_digit($stored) && (int) $stored > 0) {
            return (int) $stored;
        }

        return max(0, config(Shop::class)->returnDays);
    }

    /**
     * Caches the name and the logo for the error pages, which must not query
     * the database.
     */
    public function cacheForErrorPages(): void
    {
        $all = $this->all();

        cache()->save(self::CACHE_KEY, $all['name'], 0);
        cache()->save(self::LOGO_CACHE_KEY, ltrim(trim($all['logo']), '/'), 0);

        // The share image's size is remembered the same way
        ShareImage::forget();
    }

    /**
     * @return array<string, array{label: string, rules: string, errors?: array<string, string>}>
     */
    public function rules(): array
    {
        return [
            'name'          => ['label' => lang('Shop.admin.fields.name'), 'rules' => self::RULES['name']],
            'description'   => ['label' => lang('Shop.admin.fields.description'), 'rules' => self::RULES['description']],
            'homeTitle'     => ['label' => lang('Shop.admin.fields.homeTitle'), 'rules' => self::RULES['homeTitle']],
            'returnDays'    => ['label' => lang('Shop.admin.fields.returnDays'), 'rules' => self::RULES['returnDays']],
            'deliveryNote'  => ['label' => lang('Shop.homeAdmin.fields.deliveryNote'), 'rules' => self::RULES['deliveryNote']],
            'logo'          => ['label' => lang('Shop.admin.fields.logo'), 'rules' => self::RULES['logo'], 'errors' => ['regex_match' => lang('Shop.admin.invalidLogo')]],
            'shareImage'    => ['label' => lang('Shop.admin.fields.shareImage'), 'rules' => self::RULES['shareImage'], 'errors' => ['regex_match' => lang('Shop.admin.invalidShareImage')]],
            'adminLogo'     => ['label' => lang('Shop.admin.fields.adminLogo'), 'rules' => self::RULES['logo'], 'errors' => ['regex_match' => lang('Shop.admin.invalidLogo')]],
            'adminLogoDark' => ['label' => lang('Shop.admin.fields.adminLogoDark'), 'rules' => self::RULES['logo'], 'errors' => ['regex_match' => lang('Shop.admin.invalidLogo')]],
        ];
    }

    /**
     * Submitted values, trimmed, with whitespace in the description folded
     * to single spaces (it is a meta description).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach ([...self::FIELDS, ...array_keys(self::ADMIN_FIELDS)] as $field) {
            // A form without the newer inputs (an override) must not wipe them
            if (in_array($field, self::OPTIONAL, true) && ! array_key_exists($field, $input)) {
                continue;
            }

            $value          = $input[$field] ?? '';
            $values[$field] = trim(is_scalar($value) ? (string) $value : '');
        }

        foreach (['logo', 'shareImage', ...array_keys(self::ADMIN_FIELDS)] as $field) {
            $values[$field] = ltrim($values[$field], '/');
        }

        $values['description'] = (string) preg_replace('/\s+/u', ' ', $values['description']);

        if (array_key_exists('homeTitle', $values)) {
            $values['homeTitle'] = (string) preg_replace('/\s+/u', ' ', $values['homeTitle']);
        }

        $values['deliveryNote'] = (string) preg_replace('/\s+/u', ' ', $values['deliveryNote']);

        return $values;
    }

    /**
     * Stores the fields. An empty description is removed, so the default
     * applies again. The name is also cached for the error pages. Triggers `settings.saved` ('Shop', before, after) for
     * the audit log.
     *
     * @param array<string, string> $values normalize()d and validated
     */
    public function save(array $values): void
    {
        $before = $this->all();

        foreach (array_intersect_key($values, array_flip(self::FIELDS)) as $field => $value) {
            if ($value === '') {
                $this->settings->forget('Shop.' . $field);
            } else {
                $this->settings->set('Shop.' . $field, $value);
            }
        }

        foreach (self::ADMIN_FIELDS as $field => $key) {
            if (! array_key_exists($field, $values)) {
                continue;
            }

            if ($values[$field] === '') {
                $this->settings->forget($key);
            } else {
                $this->settings->set($key, $values[$field]);
            }
        }

        $after = $this->all();

        $this->cacheForErrorPages();

        $adminBefore = ['logo' => $before['adminLogo'], 'logoDark' => $before['adminLogoDark']];
        $adminAfter  = ['logo' => $after['adminLogo'], 'logoDark' => $after['adminLogoDark']];
        unset($before['adminLogo'], $after['adminLogo'], $before['adminLogoDark'], $after['adminLogoDark']);

        Events::trigger('settings.saved', 'Shop', $before, $after);

        if ($adminBefore !== $adminAfter) {
            Events::trigger('settings.saved', 'Admin', $adminBefore, $adminAfter);
        }
    }
}
