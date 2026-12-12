<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Orders\Config\Orders;

/**
 * Orders › Settings: how long an unpaid prepayment order is kept and how
 * long a signed order link stays valid, stored by codeigniter4/settings
 * under `Orders` (Config\Orders holds the defaults). Orders::current()
 * applies them. An empty field stores null, which turns the release off,
 * makes links never expire or hides the dispatch date; an empty text is
 * stored as an empty string.
 *
 * @internal
 */
final readonly class OrderSettings
{
    /**
     * The fields and the largest value of each.
     *
     * @var array<string, int>
     */
    public const array FIELDS = ['unpaidOrderLifetime' => 365, 'linkLifetimeDays' => 3650, 'shipWithinWorkingDays' => 365];

    /**
     * The text fields and the longest value of each, in characters.
     *
     * @var array<string, int>
     */
    public const array TEXT_FIELDS = ['madeToOrderNote' => 500];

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
        $config = Orders::current();
        $values = [];

        foreach (array_keys(self::FIELDS) as $field) {
            $values[$field] = $config->{$field} === null ? '' : (string) $config->{$field};
        }

        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            $values[$field] = $config->{$field};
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
            $rules[$field] = ['label' => lang('Orders.settings.fields.' . $field), 'rules' => 'permit_empty|is_natural|less_than_equal_to[' . $max . ']'];
        }

        foreach (self::TEXT_FIELDS as $field => $max) {
            $rules[$field] = ['label' => lang('Orders.settings.fields.' . $field), 'rules' => 'permit_empty|max_length[' . $max . ']'];
        }

        return $rules;
    }

    /**
     * Posted values, trimmed. Only the fields that were posted: a form
     * without a field (an override that predates it) leaves it as it is.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (array_keys(self::FIELDS + self::TEXT_FIELDS) as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $value          = $input[$field];
            $values[$field] = trim(is_scalar($value) ? (string) $value : '');
        }

        return $values;
    }

    /**
     * Stores the values, an empty one as null (off). Triggers
     * `settings.saved` ('Orders', before, after) for the audit log.
     *
     * @param array<string, string> $values normalize()d and validated; absent fields are kept
     */
    public function save(array $values): void
    {
        $before = $this->all();

        foreach (array_keys(self::FIELDS) as $field) {
            if (array_key_exists($field, $values)) {
                $this->settings->set('Orders.' . $field, $values[$field] === '' ? null : (int) $values[$field]);
            }
        }

        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            if (array_key_exists($field, $values)) {
                $this->settings->set('Orders.' . $field, $values[$field]);
            }
        }

        Events::trigger('settings.saved', 'Orders', $before, $this->all());
    }
}
