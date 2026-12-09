<?php

declare(strict_types=1);

namespace IgniterShop\Settings\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use IgniterShop\Settings\Validation\SettingsRules;

/**
 * The seller details stored by codeigniter4/settings under the `Seller`
 * class (IgniterShop\Settings\Config\Seller holds the defaults). Not `Shop`:
 * IgniterShop\Shop\Config\Shop already has that short name, and setting()
 * resolves a short name to whichever config class it finds first.
 *
 * Other domains read single values with setting('Seller.<field>'), e.g.
 * setting('Seller.iban'); this service reads and writes them all at once.
 */
class SellerSettings
{
    /**
     * @var list<string>
     */
    public const array FIELDS = [
        'companyName',
        'companyId',
        'taxId',
        'vatId',
        'street',
        'city',
        'zip',
        'countryCode',
        'email',
        'phone',
        'iban',
        'bic',
        'bankBeneficiary',
        'invoiceFooter',
        'tradeRegisterText',
    ];

    /**
     * Fields stored as null when empty, so the default applies.
     *
     * @var list<string>
     */
    public const array NULLABLE = ['vatId'];

    /**
     * Validation rules of normalize()d input, without labels (also what
     * catalog:import checks an imported value against). The business ids,
     * the postal code and the country use the Customers rules; the ids and
     * the postal code are checked in the format of the submitted country.
     *
     * @var array<string, string>
     */
    public const array RULES = [
        'companyName'       => 'required|max_length[191]',
        'companyId'         => 'required|valid_company_id[countryCode]',
        'taxId'             => 'permit_empty|valid_tax_id[countryCode]',
        'vatId'             => 'permit_empty|valid_vat_id[countryCode]',
        'street'            => 'required|max_length[191]',
        'city'              => 'required|max_length[100]',
        'zip'               => 'required|valid_zip[countryCode]',
        'countryCode'       => 'required|valid_country_code',
        'email'             => 'required|valid_email|max_length[191]',
        'phone'             => 'permit_empty|max_length[30]|regex_match[/\A\+?[0-9 ()-]{6,30}\z/]',
        'iban'              => 'permit_empty|valid_iban',
        'bic'               => 'permit_empty|valid_bic',
        'bankBeneficiary'   => 'permit_empty|max_length[191]',
        'invoiceFooter'     => 'permit_empty|max_length[1000]',
        'tradeRegisterText' => 'permit_empty|max_length[255]',
    ];

    private readonly Settings $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? service('settings');
    }

    /**
     * The shop's home country: the seller's country (ISO 3166-1 alpha-2,
     * upper case), '' while the seller details are not filled in. What
     * depends on a country and is not configured falls back to it.
     */
    public static function homeCountry(): string
    {
        $code = strtoupper(trim((string) (new self())->get('countryCode')));

        return preg_match('/\A[A-Z]{2}\z/', $code) === 1 ? $code : '';
    }

    /**
     * Every field with its stored value or its default.
     *
     * @return array<string, string|null>
     */
    public function all(): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $values[$field] = $this->get($field);
        }

        return $values;
    }

    public function get(string $field): ?string
    {
        $value = $this->settings->get('Seller.' . $field);

        return $value === null ? null : (string) $value;
    }

    /**
     * Validation rules for normalize()d input, see RULES.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    public function rules(): array
    {
        $labelled = [];

        foreach (self::RULES as $field => $rule) {
            $labelled[$field] = ['label' => lang('Settings.fields.' . $field), 'rules' => $rule];
        }

        return $labelled;
    }

    /**
     * Submitted values trimmed and in their stored form: upper-case codes,
     * the IBAN in groups of four, empty nullable fields as null.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string|null>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $value = $input[$field] ?? '';
            $value = is_scalar($value) ? trim((string) $value) : '';

            $value = match ($field) {
                'iban'                        => $value === '' ? '' : SettingsRules::formatIban($value),
                'bic', 'countryCode', 'vatId' => strtoupper((string) preg_replace('/\s+/', '', $value)),
                'companyId', 'taxId'          => (string) preg_replace('/\s+/', '', $value),
                default                       => $value,
            };

            $values[$field] = $value === '' && in_array($field, self::NULLABLE, true) ? null : $value;
        }

        return $values;
    }

    /**
     * Stores the given fields. A null value removes the stored one, so the
     * default from the config applies again. Triggers `settings.saved`
     * ('Seller', array $before, array $after) for the audit log.
     *
     * @param array<string, string|null> $values normalize()d and validated
     */
    public function save(array $values): void
    {
        $before = $this->all();

        foreach (array_intersect_key($values, array_flip(self::FIELDS)) as $field => $value) {
            if ($value === null) {
                $this->settings->forget('Seller.' . $field);
            } else {
                $this->settings->set('Seller.' . $field, $value);
            }
        }

        Events::trigger('settings.saved', 'Seller', $before, $this->all());
    }
}
