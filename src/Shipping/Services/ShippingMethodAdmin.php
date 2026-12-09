<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Services;

use IgniterShop\Catalog\Libraries\Slugger;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Exceptions\ShippingMethodValidationException;
use IgniterShop\Shipping\Libraries\ShippingDriverFactory;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use IgniterShop\Shipping\Models\ShippingMethodTranslationModel;
use Throwable;

/**
 * Creates and edits shipping methods for the admin: the method row and
 * its translations in one transaction, both through their models so the
 * Audit domain logs every change.
 *
 * The driver is only ever one of the registered driver codes in the Shipping
 * config; the code is set on creation (made from the name when the admin
 * leaves it empty) and never changes, because carts, orders and payment
 * rules refer to it.
 *
 * @internal
 */
final readonly class ShippingMethodAdmin
{
    /**
     * Fields of a method row this service writes. `tracking_url` goes
     * into the driver config (Orders builds the parcel link from it).
     */
    public const array FIELDS = [
        'driver', 'price_gross', 'free_from_gross', 'min_order_gross', 'max_order_gross',
        'max_weight_g', 'countries', 'is_active', 'position',
    ];

    /**
     * Translated fields.
     */
    public const array TRANSLATED_FIELDS = ['name', 'description'];

    /**
     * Longest code (shipping_methods.code).
     */
    public const int CODE_LENGTH = 50;

    private ShippingMethodModel $methods;
    private ShippingMethodTranslationModel $translations;

    public function __construct(?ShippingMethodModel $methods = null, ?ShippingMethodTranslationModel $translations = null)
    {
        $this->methods      = $methods ?? model(ShippingMethodModel::class, false);
        $this->translations = $translations ?? model(ShippingMethodTranslationModel::class, false);
    }

    /**
     * Drivers the admin may choose: code => label.
     *
     * @return array<string, string>
     */
    public static function drivers(): array
    {
        return (new ShippingDriverFactory())->labels();
    }

    public static function isAllowedDriver(string $code): bool
    {
        return array_key_exists($code, self::drivers());
    }

    /**
     * @param array<string, mixed>                $row          see FIELDS, plus `code` (empty: made from the default name)
     * @param array<string, array<string, mixed>> $translations locale => name, description
     *
     * @throws ShippingMethodValidationException
     */
    public function create(array $row, array $translations): int
    {
        return $this->transaction(function () use ($row, $translations): int {
            $code         = trim((string) ($row['code'] ?? ''));
            $data         = $this->methodRow($row);
            $data['code'] = $code !== '' ? $code : $this->codeFor((string) ($translations[config('App')->defaultLocale]['name'] ?? ''));

            $id = $this->methods->insert($data);

            if ($id === false) {
                throw ShippingMethodValidationException::withErrors($this->methods->errors());
            }

            $this->saveTranslations((int) $id, $translations);

            return (int) $id;
        });
    }

    /**
     * A free code made from a name: "Kuriér DPD" => "kurier_dpd", then
     * "kurier_dpd_2", … (lowercase letters, digits and underscores).
     */
    public function codeFor(string $name): string
    {
        $base = str_replace('-', '_', Slugger::slugify($name, self::CODE_LENGTH - 4));
        $base = $base === '' ? 'shipping' : $base;
        $code = $base;

        for ($number = 2; $this->methods->where('code', $code)->countAllResults() > 0; $number++) {
            $code = $base . '_' . $number;
        }

        return $code;
    }

    /**
     * @param array<string, mixed>                $row          see FIELDS; `code` is ignored
     * @param array<string, array<string, mixed>> $translations locale => name, description
     *
     * @throws ShippingMethodValidationException
     */
    public function update(ShippingMethod $method, array $row, array $translations): void
    {
        $this->transaction(function () use ($method, $row, $translations): int {
            if ($this->methods->update($method->id, $this->methodRow($row, $method->settings(), $method->driverCode())) === false) {
                throw ShippingMethodValidationException::withErrors($this->methods->errors());
            }

            $this->saveTranslations((int) $method->id, $translations);

            return (int) $method->id;
        });
    }

    /**
     * @param array<string, mixed> $row           see FIELDS, plus `tracking_url`
     * @param array<string, mixed> $config        the method's current driver config
     * @param string|null          $currentDriver the stored driver when editing
     *
     * @return array<string, mixed>
     *
     * @throws ShippingMethodValidationException
     */
    private function methodRow(array $row, array $config = [], ?string $currentDriver = null): array
    {
        $this->assertDriver((string) ($row['driver'] ?? ''), $currentDriver);

        $data = array_intersect_key($row, array_flip(self::FIELDS));

        $data['countries'] = isset($row['countries']) && is_array($row['countries']) && $row['countries'] !== []
            ? json_encode(array_values($row['countries']), JSON_THROW_ON_ERROR)
            : null;

        if (array_key_exists('tracking_url', $row)) {
            $data['config'] = $this->config($config, $row['tracking_url']);
        }

        return $data;
    }

    /**
     * The driver config with the tracking link template set or removed;
     * other keys are kept as they are.
     *
     * @param array<string, mixed> $config
     */
    private function config(array $config, mixed $trackingUrl): ?string
    {
        if (is_string($trackingUrl) && $trackingUrl !== '') {
            $config['tracking_url'] = $trackingUrl;
        } else {
            unset($config['tracking_url']);
        }

        return $config === [] ? null : json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * A new driver must be on the whitelist. A method whose stored driver
     * is not (an unknown code, or dropped from the list) keeps that driver:
     * it is shown read-only and any change is refused, so the admin never
     * swaps it for another one by accident.
     *
     * @throws ShippingMethodValidationException
     */
    private function assertDriver(string $driver, ?string $currentDriver): void
    {
        if ($currentDriver !== null && ! self::isAllowedDriver($currentDriver)) {
            if ($driver !== $currentDriver) {
                throw ShippingMethodValidationException::withErrors(['driver' => lang('Shipping.admin.validation.driverLocked')]);
            }

            return;
        }

        if (! self::isAllowedDriver($driver)) {
            throw ShippingMethodValidationException::withErrors(['driver' => lang('Shipping.admin.validation.driver')]);
        }
    }

    /**
     * Writes each locale with a name; a locale left without a name loses
     * its translation. The default locale always needs a name.
     *
     * @param array<string, array<string, mixed>> $translations
     *
     * @throws ShippingMethodValidationException
     */
    private function saveTranslations(int $methodId, array $translations): void
    {
        $default = config('App')->defaultLocale;

        if (trim((string) ($translations[$default]['name'] ?? '')) === '') {
            throw ShippingMethodValidationException::withErrors(['translations.' . $default . '.name' => lang('Shipping.admin.validation.defaultName')]);
        }

        // Only the locales the form sent: a language switched off in the
        // shop keeps its texts until it is switched on again.
        foreach (array_intersect(config('App')->supportedLocales, array_keys($translations)) as $locale) {
            $existing = $this->translations->where('shipping_method_id', $methodId)->where('locale', $locale)->first();
            $name     = trim((string) ($translations[$locale]['name'] ?? ''));

            if ($name === '') {
                if ($existing !== null) {
                    $this->translations->delete($existing->id);
                }

                continue;
            }

            $description = trim((string) ($translations[$locale]['description'] ?? ''));
            $data        = [
                'shipping_method_id' => $methodId,
                'locale'             => $locale,
                'name'               => $name,
                'description'        => $description === '' ? null : $description,
            ];

            $saved = $existing === null ? $this->translations->insert($data, false) : $this->translations->update($existing->id, $data);

            if ($saved === false) {
                throw ShippingMethodValidationException::withErrors($this->translations->errors());
            }
        }
    }

    /**
     * @param callable(): int $callback
     */
    private function transaction(callable $callback): int
    {
        $db = db_connect();
        $db->transException(true)->transBegin();

        try {
            $result = $callback();
            $db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        } finally {
            $db->transException(false);
        }
    }
}
