<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;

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
    public const array FIELDS = ['name', 'description', 'logo', 'shareImage', 'deliveryNote'];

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
        'deliveryNote' => 'permit_empty|max_length[300]',
        'shareImage'   => 'permit_empty|max_length[255]|regex_match[/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|webp|jpe?g)\z/i]',
        'logo'         => 'permit_empty|max_length[255]|regex_match[/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|svg|webp|jpe?g)\z/i]',
    ];

    /**
     * The admin's own logo (IgniterShop\Admin\Config\Admin::$logo), set on
     * the same form as `adminLogo`.
     */
    public const string ADMIN_LOGO = 'Admin.logo';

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

        $adminLogo           = $this->settings->get(self::ADMIN_LOGO);
        $values['adminLogo'] = is_scalar($adminLogo) ? (string) $adminLogo : '';

        return $values;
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
    }

    /**
     * @return array<string, array{label: string, rules: string, errors?: array<string, string>}>
     */
    public function rules(): array
    {
        return [
            'name'         => ['label' => lang('Shop.admin.fields.name'), 'rules' => self::RULES['name']],
            'description'  => ['label' => lang('Shop.admin.fields.description'), 'rules' => self::RULES['description']],
            'deliveryNote' => ['label' => lang('Shop.homeAdmin.fields.deliveryNote'), 'rules' => self::RULES['deliveryNote']],
            'logo'         => ['label' => lang('Shop.admin.fields.logo'), 'rules' => self::RULES['logo'], 'errors' => ['regex_match' => lang('Shop.admin.invalidLogo')]],
            'shareImage'   => ['label' => lang('Shop.admin.fields.shareImage'), 'rules' => self::RULES['shareImage'], 'errors' => ['regex_match' => lang('Shop.admin.invalidShareImage')]],
            'adminLogo'    => ['label' => lang('Shop.admin.fields.adminLogo'), 'rules' => self::RULES['logo'], 'errors' => ['regex_match' => lang('Shop.admin.invalidLogo')]],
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

        foreach ([...self::FIELDS, 'adminLogo'] as $field) {
            $value          = $input[$field] ?? '';
            $values[$field] = trim(is_scalar($value) ? (string) $value : '');
        }

        $values['logo']       = ltrim($values['logo'], '/');
        $values['shareImage'] = ltrim($values['shareImage'], '/');
        $values['adminLogo']  = ltrim($values['adminLogo'], '/');

        $values['description']  = (string) preg_replace('/\s+/u', ' ', $values['description']);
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

        if (array_key_exists('adminLogo', $values)) {
            if ($values['adminLogo'] === '') {
                $this->settings->forget(self::ADMIN_LOGO);
            } else {
                $this->settings->set(self::ADMIN_LOGO, $values['adminLogo']);
            }
        }

        $after = $this->all();

        $this->cacheForErrorPages();

        $adminBefore = ['logo' => $before['adminLogo']];
        $adminAfter  = ['logo' => $after['adminLogo']];
        unset($before['adminLogo'], $after['adminLogo']);

        Events::trigger('settings.saved', 'Shop', $before, $after);

        if ($adminBefore !== $adminAfter) {
            Events::trigger('settings.saved', 'Admin', $adminBefore, $adminAfter);
        }
    }
}
