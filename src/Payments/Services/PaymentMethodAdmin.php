<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Services;

use IgniterShop\Catalog\Libraries\Slugger;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Exceptions\PaymentMethodValidationException;
use IgniterShop\Payments\Libraries\PaymentDriverFactory;
use IgniterShop\Payments\Models\PaymentMethodModel;
use IgniterShop\Payments\Models\PaymentMethodTranslationModel;
use IgniterShop\Shipping\Services\ShippingService;
use Throwable;

/**
 * Creates and edits payment methods for the admin: the method row and
 * its translations in one transaction, both through their models so the
 * Audit domain logs every change.
 *
 * The driver is only ever one of the registered driver codes in the Payments
 * config; the code is set on creation (made from the name when the admin
 * leaves it empty) and never changes, because carts and orders refer to it. The allowed shipping methods must exist.
 *
 * @internal
 */
final readonly class PaymentMethodAdmin
{
    /**
     * Fields of a method row this service writes.
     */
    public const array FIELDS = ['driver', 'fee_gross', 'allowed_shipping_codes', 'is_active', 'position'];

    /**
     * Translated fields.
     */
    public const array TRANSLATED_FIELDS = ['name', 'description'];

    /**
     * Longest code (payment_methods.code).
     */
    public const int CODE_LENGTH = 50;

    private PaymentMethodModel $methods;
    private PaymentMethodTranslationModel $translations;

    public function __construct(?PaymentMethodModel $methods = null, ?PaymentMethodTranslationModel $translations = null)
    {
        $this->methods      = $methods ?? model(PaymentMethodModel::class, false);
        $this->translations = $translations ?? model(PaymentMethodTranslationModel::class, false);
    }

    /**
     * Drivers the admin may choose: code => label.
     *
     * @return array<string, string>
     */
    public static function drivers(): array
    {
        return (new PaymentDriverFactory())->labels();
    }

    public static function isAllowedDriver(string $code): bool
    {
        return array_key_exists($code, self::drivers());
    }

    /**
     * @param array<string, mixed>                $row          see FIELDS, plus `code` (empty: made from the default name)
     * @param array<string, array<string, mixed>> $translations locale => name, description
     *
     * @throws PaymentMethodValidationException
     */
    public function create(array $row, array $translations): int
    {
        return $this->transaction(function () use ($row, $translations): int {
            $code         = trim((string) ($row['code'] ?? ''));
            $data         = $this->methodRow($row);
            $data['code'] = $code !== '' ? $code : $this->codeFor((string) ($translations[config('App')->defaultLocale]['name'] ?? ''));

            $id = $this->methods->insert($data);

            if ($id === false) {
                throw PaymentMethodValidationException::withErrors($this->methods->errors());
            }

            $this->saveTranslations((int) $id, $translations);

            return (int) $id;
        });
    }

    /**
     * A free code made from a name: "Platba kartou" => "platba_kartou", then
     * "platba_kartou_2", … (lowercase letters, digits and underscores).
     */
    public function codeFor(string $name): string
    {
        $base = str_replace('-', '_', Slugger::slugify($name, self::CODE_LENGTH - 4));
        $base = $base === '' ? 'payment' : $base;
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
     * @throws PaymentMethodValidationException
     */
    public function update(PaymentMethod $method, array $row, array $translations): void
    {
        $this->transaction(function () use ($method, $row, $translations): int {
            if ($this->methods->update($method->id, $this->methodRow($row, $method->driverCode())) === false) {
                throw PaymentMethodValidationException::withErrors($this->methods->errors());
            }

            $this->saveTranslations((int) $method->id, $translations);

            return (int) $method->id;
        });
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     *
     * @throws PaymentMethodValidationException
     */
    private function methodRow(array $row, ?string $currentDriver = null): array
    {
        $this->assertDriver((string) ($row['driver'] ?? ''), $currentDriver);

        $data = array_intersect_key($row, array_flip(self::FIELDS));

        // null allows every shipping method; a list must name existing ones.
        $codes = $row['allowed_shipping_codes'] ?? null;

        if (is_array($codes)) {
            $codes = array_values(array_unique(array_map(strval(...), $codes)));
            $known = array_keys((new ShippingService())->methodNames());

            if ($codes === [] || array_diff($codes, $known) !== []) {
                throw PaymentMethodValidationException::withErrors(['allowed_shipping_codes' => lang('Payments.admin.validation.allowedShipping')]);
            }

            $data['allowed_shipping_codes'] = json_encode($codes, JSON_THROW_ON_ERROR);
        } else {
            $data['allowed_shipping_codes'] = null;
        }

        return $data;
    }

    /**
     * A new driver must be on the whitelist. A method whose stored driver
     * is not (an unknown code, or dropped from the list) keeps that driver:
     * it is shown read-only and any change is refused, so the admin never
     * swaps it for another one by accident.
     *
     * @throws PaymentMethodValidationException
     */
    private function assertDriver(string $driver, ?string $currentDriver): void
    {
        if ($currentDriver !== null && ! self::isAllowedDriver($currentDriver)) {
            if ($driver !== $currentDriver) {
                throw PaymentMethodValidationException::withErrors(['driver' => lang('Payments.admin.validation.driverLocked')]);
            }

            return;
        }

        if (! self::isAllowedDriver($driver)) {
            throw PaymentMethodValidationException::withErrors(['driver' => lang('Payments.admin.validation.driver')]);
        }
    }

    /**
     * Writes each locale with a name; a locale left without a name loses
     * its translation. The default locale always needs a name.
     *
     * @param array<string, array<string, mixed>> $translations
     *
     * @throws PaymentMethodValidationException
     */
    private function saveTranslations(int $methodId, array $translations): void
    {
        $default = config('App')->defaultLocale;

        if (trim((string) ($translations[$default]['name'] ?? '')) === '') {
            throw PaymentMethodValidationException::withErrors(['translations.' . $default . '.name' => lang('Payments.admin.validation.defaultName')]);
        }

        // Only the locales the form sent: a language switched off in the
        // shop keeps its texts until it is switched on again.
        foreach (array_intersect(config('App')->supportedLocales, array_keys($translations)) as $locale) {
            $existing = $this->translations->where('payment_method_id', $methodId)->where('locale', $locale)->first();
            $name     = trim((string) ($translations[$locale]['name'] ?? ''));

            if ($name === '') {
                if ($existing !== null) {
                    $this->translations->delete($existing->id);
                }

                continue;
            }

            $description = trim((string) ($translations[$locale]['description'] ?? ''));
            $data        = [
                'payment_method_id' => $methodId,
                'locale'            => $locale,
                'name'              => $name,
                'description'       => $description === '' ? null : $description,
            ];

            $saved = $existing === null ? $this->translations->insert($data, false) : $this->translations->update($existing->id, $data);

            if ($saved === false) {
                throw PaymentMethodValidationException::withErrors($this->translations->errors());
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
