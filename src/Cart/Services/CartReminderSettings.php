<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Cart\Config\CartReminders;

/**
 * Marketing › Cart reminders: the switch and the timing, stored by
 * codeigniter4/settings under `CartReminders` (Config\CartReminders holds
 * the defaults). CartReminders::current() applies them.
 *
 * @internal
 */
final readonly class CartReminderSettings
{
    /**
     * @var list<string>
     */
    public const array FIELDS = ['enabled', 'requireMarketingConsent', 'delayHours', 'maxAgeHours', 'secondReminderAfterHours'];

    /**
     * @var list<string>
     */
    public const array SWITCHES = ['enabled', 'requireMarketingConsent'];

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
        $config = CartReminders::current();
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
        $rules = [
            'delayHours'               => 'required|is_natural_no_zero|less_than_equal_to[168]',
            'maxAgeHours'              => 'required|is_natural_no_zero|less_than_equal_to[720]',
            'secondReminderAfterHours' => 'required|is_natural|less_than_equal_to[336]',
        ];

        $labelled = [];

        foreach ($rules as $field => $rule) {
            $labelled[$field] = ['label' => lang('Cart.reminder.admin.fields.' . $field), 'rules' => $rule];
        }

        return $labelled;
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
     * Stores the values. Triggers `settings.saved` ('CartReminders', before,
     * after) for the audit log.
     *
     * @param array<string, bool|string> $values normalize()d and validated
     */
    public function save(array $values): void
    {
        $before = $this->all();

        foreach (self::FIELDS as $field) {
            $value = $values[$field];
            $this->settings->set('CartReminders.' . $field, is_bool($value) ? $value : (int) $value);
        }

        Events::trigger('settings.saved', 'CartReminders', array_map(self::scalar(...), $before), array_map(self::scalar(...), $this->all()));
    }

    private static function scalar(bool|int $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }
}
