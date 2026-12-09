<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Reviews\Config\Reviews;

/**
 * Marketing › Reviews › Settings: publishing and review requests, stored by
 * codeigniter4/settings under `Reviews` (Config\Reviews holds the
 * defaults). Reviews::current() applies them.
 *
 * @internal
 */
final readonly class ReviewSettings
{
    /**
     * @var list<string>
     */
    public const array FIELDS = ['autoApprove', 'requestsEnabled', 'requireMarketingConsent', 'requestDelayDays', 'requestMaxAgeDays'];

    /**
     * @var list<string>
     */
    public const array SWITCHES = ['autoApprove', 'requestsEnabled', 'requireMarketingConsent'];

    private Settings $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? service('settings');
    }

    /**
     * The values in use, for the form.
     *
     * @return array<string, bool|int>
     */
    public function all(): array
    {
        $config = Reviews::current();
        $values = [];

        foreach (self::FIELDS as $field) {
            $values[$field] = $config->{$field};
        }

        return $values;
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    public function rules(): array
    {
        return [
            'requestDelayDays'  => ['label' => lang('Reviews.admin.fields.requestDelayDays'), 'rules' => 'required|is_natural_no_zero|less_than_equal_to[90]'],
            'requestMaxAgeDays' => ['label' => lang('Reviews.admin.fields.requestMaxAgeDays'), 'rules' => 'required|is_natural_no_zero|less_than_equal_to[365]'],
        ];
    }

    /**
     * Posted values: the switches as booleans (an unticked box is not
     * posted), the numbers as typed.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, bool|string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $value          = $input[$field] ?? '';
            $values[$field] = in_array($field, self::SWITCHES, true) ? $value === '1' : trim(is_scalar($value) ? (string) $value : '');
        }

        return $values;
    }

    /**
     * Stores the values. Triggers `settings.saved` ('Reviews', before,
     * after) for the audit log.
     *
     * @param array<string, bool|string> $values normalize()d and validated
     */
    public function save(array $values): void
    {
        $before = $this->all();

        foreach (self::FIELDS as $field) {
            $value = $values[$field];
            $this->settings->set('Reviews.' . $field, is_bool($value) ? $value : (int) $value);
        }

        Events::trigger('settings.saved', 'Reviews', array_map(self::scalar(...), $before), array_map(self::scalar(...), $this->all()));
    }

    private static function scalar(bool|int $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }
}
