<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Wishlist\Config\Wishlist;

/**
 * Marketing › Wishlists › Settings: who may keep a list and how long it
 * may be, stored by codeigniter4/settings under `Wishlist`
 * (Config\Wishlist holds the defaults). Wishlist::current() applies them.
 *
 * @internal
 */
final readonly class WishlistSettings
{
    /**
     * @var list<string>
     */
    public const array FIELDS = ['guestsEnabled', 'maxItems'];

    /**
     * @var list<string>
     */
    public const array SWITCHES = ['guestsEnabled'];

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
        $config = Wishlist::current();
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
            'maxItems' => ['label' => lang('Wishlist.admin.settings.fields.maxItems'), 'rules' => 'required|is_natural_no_zero|less_than_equal_to[1000]'],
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
     * Stores the values. Triggers `settings.saved` ('Wishlist', before,
     * after) for the audit log.
     *
     * @param array<string, bool|string> $values normalize()d and validated
     */
    public function save(array $values): void
    {
        $before = $this->all();

        foreach (self::FIELDS as $field) {
            $value = $values[$field];
            $this->settings->set('Wishlist.' . $field, is_bool($value) ? $value : (int) $value);
        }

        Events::trigger('settings.saved', 'Wishlist', array_map(self::scalar(...), $before), array_map(self::scalar(...), $this->all()));
    }

    private static function scalar(bool|int $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }
}
