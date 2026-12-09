<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Inquiries\Config\Inquiries;

/**
 * Requests › Settings: the budget of accepted requests and how long their
 * photos are kept, stored by codeigniter4/settings under `Inquiries`
 * (Config\Inquiries holds the defaults). Inquiries::current() applies
 * them. An empty field stores null, which turns that limit off.
 *
 * @internal
 */
final readonly class InquirySettings
{
    /**
     * The fields and the largest value of each.
     *
     * @var array<string, int>
     */
    public const array FIELDS = [
        'anonymousPerHour'   => 10000,
        'anonymousPerDay'    => 100000,
        'perEmailPerDay'     => 1000,
        'closedPhotoDays'    => 3650,
        'photoRetentionDays' => 3650,
    ];

    /**
     * Fields where 0 would delete photos at once, so the smallest value is 1.
     *
     * @var list<string>
     */
    public const array DAYS = ['closedPhotoDays', 'photoRetentionDays'];

    private Settings $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? service('settings');
    }

    /**
     * The values in use, for the form; an empty string where it is off.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $config = Inquiries::current();
        $values = [];

        foreach (array_keys(self::FIELDS) as $field) {
            $values[$field] = $config->{$field} === null ? '' : (string) $config->{$field};
        }

        return $values;
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (self::FIELDS as $field => $max) {
            $natural       = in_array($field, self::DAYS, true) ? 'is_natural_no_zero' : 'is_natural';
            $rules[$field] = ['label' => lang('Inquiries.settings.fields.' . $field), 'rules' => 'permit_empty|' . $natural . '|less_than_equal_to[' . $max . ']'];
        }

        return $rules;
    }

    /**
     * Posted values, trimmed.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (array_keys(self::FIELDS) as $field) {
            $value          = $input[$field] ?? '';
            $values[$field] = trim(is_scalar($value) ? (string) $value : '');
        }

        return $values;
    }

    /**
     * Stores the values, an empty one as null (off). Triggers
     * `settings.saved` ('Inquiries', before, after) for the audit log.
     *
     * @param array<string, string> $values normalize()d and validated
     */
    public function save(array $values): void
    {
        $before = $this->all();

        foreach (array_keys(self::FIELDS) as $field) {
            $this->settings->set('Inquiries.' . $field, $values[$field] === '' ? null : (int) $values[$field]);
        }

        Events::trigger('settings.saved', 'Inquiries', $before, $this->all());
    }
}
