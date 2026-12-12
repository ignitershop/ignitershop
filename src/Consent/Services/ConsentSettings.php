<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Settings\Settings;
use IgniterShop\Consent\Libraries\Tools;

/**
 * Marketing › Cookies and measuring: the tool ids and the consent version,
 * stored by codeigniter4/settings under `Consent`.
 *
 * @internal
 */
final readonly class ConsentSettings
{
    /**
     * @var list<string>
     */
    public const array FIELDS = ['ga4Ids', 'googleAdsId', 'metaPixelId', 'umamiSrc', 'umamiWebsiteId'];

    private Settings $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? service('settings');
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $value          = $this->settings->get('Consent.' . $field);
            $values[$field] = is_scalar($value) ? (string) $value : '';
        }

        return $values;
    }

    /**
     * Trimmed values; the GA4 ids as a clean comma-separated list.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $value          = $input[$field] ?? '';
            $values[$field] = trim(is_scalar($value) ? (string) $value : '');
        }

        $ids                      = array_filter(array_map(static fn (string $id): string => strtoupper(trim($id)), explode(',', $values['ga4Ids'])), static fn (string $id): bool => $id !== '');
        $values['ga4Ids']         = implode(', ', $ids);
        $values['googleAdsId']    = strtoupper($values['googleAdsId']);
        $values['umamiWebsiteId'] = strtolower($values['umamiWebsiteId']);

        return $values;
    }

    /**
     * Field => message for every value in the wrong format.
     *
     * @param array<string, string> $values normalize()d
     *
     * @return array<string, string>
     */
    public function errors(array $values): array
    {
        $errors = [];

        foreach (explode(',', $values['ga4Ids']) as $id) {
            if (trim($id) !== '' && preg_match(Tools::GA4_PATTERN, trim($id)) !== 1) {
                $errors['ga4Ids'] = lang('Consent.admin.invalid.ga4Ids');
            }
        }

        foreach (['googleAdsId' => Tools::ADS_PATTERN, 'metaPixelId' => Tools::META_PATTERN, 'umamiWebsiteId' => Tools::UMAMI_ID_PATTERN] as $field => $pattern) {
            if ($values[$field] !== '' && preg_match($pattern, $values[$field]) !== 1) {
                $errors[$field] = lang('Consent.admin.invalid.' . $field);
            }
        }

        if ($values['umamiSrc'] !== '' && (! Tools::isHttpsUrl($values['umamiSrc']) || strlen($values['umamiSrc']) > 255)) {
            $errors['umamiSrc'] = lang('Consent.admin.invalid.umamiSrc');
        }

        if (($values['umamiSrc'] === '') !== ($values['umamiWebsiteId'] === '') && ! isset($errors['umamiSrc'], $errors['umamiWebsiteId'])) {
            $errors['umamiWebsiteId'] ??= lang('Consent.admin.invalid.umamiBoth');
        }

        return $errors;
    }

    /**
     * Stores the ids; with $askAgain, or when a category is newly offered
     * (a first GA4 id, a first Ads or Meta id), the consent version goes up,
     * so every visitor's choice no longer counts. Triggers `settings.saved`
     * ('Consent', before, after) for the audit log.
     *
     * @param array<string, string> $values normalize()d, without errors()
     */
    public function save(array $values, bool $askAgain): void
    {
        $before        = [...$this->all(), 'version' => (string) (new Tools())->version()];
        $offeredBefore = array_keys((new Tools())->offer());

        foreach (self::FIELDS as $field) {
            if ($values[$field] === '') {
                $this->settings->forget('Consent.' . $field);
            } else {
                $this->settings->set('Consent.' . $field, $values[$field]);
            }
        }

        // A category that was not asked about before makes older choices
        // incomplete: ask everyone again, whatever the box says
        $added = array_diff(array_keys((new Tools())->offer()), $offeredBefore) !== [];

        if ($askAgain || $added) {
            $this->settings->set('Consent.version', (new Tools())->version() + 1);
        }

        Events::trigger('settings.saved', 'Consent', $before, [...$this->all(), 'version' => (string) (new Tools())->version()]);
    }

    /**
     * Choices recorded in the last 30 days, for the admin page.
     *
     * @return array{total: int, analytics: int, marketing: int}
     */
    public function recentRecords(): array
    {
        $row = db_connect()->table('consent_records')
            ->select('COUNT(*) AS total, COALESCE(SUM(analytics), 0) AS analytics, COALESCE(SUM(marketing), 0) AS marketing')
            ->where('created_at >=', Time::now()->subDays(30)->toDateTimeString())
            ->get()
            ->getRowArray() ?? [];

        return ['total' => (int) ($row['total'] ?? 0), 'analytics' => (int) ($row['analytics'] ?? 0), 'marketing' => (int) ($row['marketing'] ?? 0)];
    }
}
