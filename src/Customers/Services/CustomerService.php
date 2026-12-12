<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Exceptions\CustomerException;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Users\Services\StaffService;
use Throwable;

/**
 * Customer lifecycle: guest checkout, linking to a Shield user, addresses,
 * marketing consent and GDPR anonymisation.
 *
 * @internal
 */
final readonly class CustomerService
{
    /**
     * Fields a checkout may fill in on a new customer.
     */
    public const array DETAIL_FIELDS = ['first_name', 'last_name', 'phone', 'company_name', 'company_id', 'tax_id', 'vat_id'];

    /**
     * Fields staff may edit on a customer. Marketing consent is not one of
     * them: only the customer can give it.
     */
    public const array EDITABLE_FIELDS = ['email', ...self::DETAIL_FIELDS];

    /**
     * Fields of an address a caller may set.
     */
    public const array ADDRESS_FIELDS = ['type', 'name', 'company', 'street', 'city', 'zip', 'country_code', 'phone'];

    /**
     * Fired by anonymise() with the customer id and the former e-mail.
     */
    public const string ERASED_EVENT = 'customer.erased';

    private CustomerModel $customers;
    private CustomerAddressModel $addresses;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(?CustomerModel $customers = null, ?CustomerAddressModel $addresses = null)
    {
        $this->customers = $customers ?? model(CustomerModel::class, false);
        $this->addresses = $addresses ?? model(CustomerAddressModel::class, false);
        $this->db        = db_connect();
    }

    /**
     * The customer for a checkout e-mail; a new guest customer if there is none.
     *
     * An existing customer is returned unchanged: anyone can type any e-mail
     * at checkout, so $details never overwrite stored data.
     *
     * @param array<string, mixed> $details Only DETAIL_FIELDS are used, and `billing_country_code`
     *                                      to check the business ids in that country's format.
     *
     * @throws CustomerException When the e-mail or details are invalid.
     */
    public function findOrCreateForEmail(string $email, array $details = []): Customer
    {
        $email    = CustomerModel::normaliseEmail($email);
        $existing = $this->customers->findByEmail($email);

        if ($existing instanceof Customer) {
            return $existing;
        }

        return $this->createForEmail($email, $details);
    }

    /**
     * The guest customer for a guest checkout e-mail; a new one if there is none.
     *
     * Unlike findOrCreateForEmail(), a customer linked to an account is never
     * returned: typing someone's e-mail at checkout must not put an order
     * into their account. When the e-mail belongs to an account's customer,
     * the order gets a separate guest customer with the same e-mail.
     *
     * @param array<string, mixed> $details See findOrCreateForEmail().
     *
     * @throws CustomerException When the e-mail or details are invalid.
     */
    public function findOrCreateGuestForEmail(string $email, array $details = []): Customer
    {
        $email    = CustomerModel::normaliseEmail($email);
        $existing = $this->customers->findGuestByEmail($email);

        if ($existing instanceof Customer) {
            return $existing;
        }

        return $this->createForEmail($email, $details);
    }

    /**
     * The country the customer's business ids belong to: that of the
     * default billing address, else of the oldest billing address, null
     * when the customer has none.
     */
    public function billingCountry(int $customerId): ?string
    {
        $addresses = $this->addresses->forCustomer($customerId, CustomerAddress::TYPE_BILLING);

        return $addresses === [] ? null : strtoupper((string) $addresses[0]->country_code);
    }

    /**
     * Links the guest customer with the user's e-mail to the user.
     *
     * Only a verified (activated) user is linked, so nobody can claim another
     * person's order history by registering with their e-mail. A staff
     * account is never linked to a guest customer. Returns the
     * linked customer, or null when there is nothing to link.
     */
    public function linkUser(User $user): ?Customer
    {
        $email = $user->getEmail();

        if ($user->id === null || $email === null || $email === '' || ! $user->isActivated()) {
            return null;
        }

        $userId = (int) $user->id;
        $linked = $this->customers->findByUserId($userId);

        if ($linked instanceof Customer) {
            return $linked;
        }

        // Staff and customer accounts are kept apart: a staff account never
        // gets a guest's orders. A record linked earlier stays as it is.
        if (StaffService::isStaff($user)) {
            return null;
        }

        $customer = $this->customers->findByEmail($email);

        if (! $customer instanceof Customer || ! $customer->isGuest()) {
            return null;
        }

        $this->updateCustomer((int) $customer->id, ['user_id' => $userId]);

        return $this->getCustomer((int) $customer->id);
    }

    /**
     * Saves an address. The first address of a type, or one passed with
     * `is_default` set, becomes the default for that type.
     *
     * @param array<string, mixed> $data Only ADDRESS_FIELDS and is_default are used.
     *
     * @throws CustomerException
     */
    public function addAddress(int $customerId, array $data): CustomerAddress
    {
        $this->getLiveCustomer($customerId);

        $row                = $this->onlyFields($data, self::ADDRESS_FIELDS);
        $row['customer_id'] = $customerId;
        $type               = $row['type'] ?? '';

        if (! is_string($type) || ! in_array($type, CustomerAddress::TYPES, true)) {
            throw CustomerException::forInvalidType(is_string($type) ? $type : '');
        }

        $makeDefault = ($data['is_default'] ?? false) === true
            || ! $this->addresses->findDefault($customerId, $type) instanceof CustomerAddress;

        $addressId = $this->transactional(function () use ($row, $makeDefault, $customerId, $type): int {
            if ($makeDefault) {
                $this->clearDefault($customerId, $type);
            }

            $row['is_default'] = $makeDefault ? 1 : 0;

            $id = $this->addresses->insert($row);

            if ($id === false) {
                throw CustomerException::forInvalidData($this->addresses->errors());
            }

            return (int) $id;
        });

        $address = $this->addresses->find($addressId);
        assert($address instanceof CustomerAddress);

        return $address;
    }

    /**
     * Makes the address the default of its type for the customer.
     *
     * @throws CustomerException
     */
    public function setDefaultAddress(int $customerId, int $addressId): void
    {
        $address = $this->addresses->where('customer_id', $customerId)->find($addressId);

        if (! $address instanceof CustomerAddress) {
            throw CustomerException::forAddressNotFound($addressId, $customerId);
        }

        $this->transactional(function () use ($customerId, $address): void {
            $this->clearDefault($customerId, $address->type);
            $this->addresses->update($address->id, ['is_default' => 1]);
        });
    }

    /**
     * Leaves the customer without a default address of the given type.
     *
     * @throws CustomerException
     */
    public function unsetDefaultAddress(int $customerId, string $type): void
    {
        if (! in_array($type, CustomerAddress::TYPES, true)) {
            throw CustomerException::forInvalidType($type);
        }

        $this->clearDefault($customerId, $type);
    }

    /**
     * Staff edit of the contact details and business IDs, validated with
     * the model rules (CustomerRules), the business IDs in the format of
     * the customer's billing country. A changed e-mail must not be used by
     * another live customer; an unchanged one is kept even when an account's
     * customer shares it (a guest checkout with that e-mail gets its own
     * guest customer). The login e-mail of a linked account is not changed.
     *
     * Fires `customer.updated` (customer id, EDITABLE_FIELDS before and
     * after) once saved.
     *
     * @param array<string, mixed> $data Only EDITABLE_FIELDS are used; blank values become null.
     *
     * @throws CustomerException When the customer is anonymised or the data is invalid.
     */
    public function updateDetails(int $customerId, array $data): Customer
    {
        $before = self::editableValues($this->getLiveCustomer($customerId));

        $row = $this->onlyFields($data, self::EDITABLE_FIELDS);

        if (array_key_exists('email', $row)) {
            $row['email'] = is_string($row['email']) ? CustomerModel::normaliseEmail($row['email']) : '';
            $changed      = $row['email'] !== mb_strtolower(trim((string) $before['email']));
            $other        = $row['email'] === '' || ! $changed ? null : $this->customers->findByEmail($row['email']);

            if ($other instanceof Customer && $other->id !== $customerId) {
                $message = lang('Customers.validation.emailTaken');

                throw CustomerException::forInvalidData(['email' => is_string($message) ? $message : 'Customers.validation.emailTaken']);
            }
        }

        // update() with an empty row would throw "There is no data to update".
        if ($row !== []) {
            $this->updateCustomer($customerId, [...$row, CustomerModel::COUNTRY_FIELD => $this->billingCountry($customerId)]);
        }

        $updated = $this->getCustomer($customerId);

        Events::trigger('customer.updated', $customerId, $before, self::editableValues($updated));

        return $updated;
    }

    /**
     * Records that the customer gave (or withdrew) marketing consent.
     *
     * Consent is only ever given by an explicit act of the customer, so the
     * caller passes true only for a box the customer ticked. Giving consent
     * again keeps the time it was first given; withdrawing clears it.
     *
     * @throws CustomerException
     */
    public function recordMarketingConsent(int $customerId, bool $granted): Customer
    {
        $customer = $this->getLiveCustomer($customerId);

        if ($granted && $customer->hasMarketingConsent()) {
            return $customer;
        }

        $this->updateCustomer($customerId, [
            'marketing_consent_at' => $granted ? Time::now()->toDateTimeString() : null,
        ]);

        return $this->getCustomer($customerId);
    }

    /**
     * GDPR erasure: replaces the customer's personal data with placeholders.
     *
     * The row and its id stay, so orders and invoices (which keep their own
     * snapshot of the data for the statutory period) still reference it. The
     * link to the user and saved addresses are removed. Running it twice is
     * harmless.
     *
     * Fires ERASED_EVENT (customer id, the former e-mail) inside the same
     * transaction, so other domains erase what they keep about the person
     * (carts, reviews) together with the record.
     *
     * @throws CustomerException
     */
    public function anonymise(int $customerId): Customer
    {
        $customer = $this->customers->withDeleted()->find($customerId);

        if (! $customer instanceof Customer) {
            throw CustomerException::forCustomerNotFound($customerId);
        }

        if ($customer->isAnonymised()) {
            return $customer;
        }

        $formerEmail = mb_strtolower(trim((string) $customer->email));

        $this->transactional(function () use ($customerId, $formerEmail): void {
            $this->addresses->where('customer_id', $customerId)->delete();

            $this->updateCustomer($customerId, [
                'user_id'              => null,
                'email'                => sprintf('anonymised-%d@anonymised.invalid', $customerId),
                'first_name'           => null,
                'last_name'            => null,
                'phone'                => null,
                'company_name'         => null,
                'company_id'           => null,
                'tax_id'               => null,
                'vat_id'               => null,
                'marketing_consent_at' => null,
                'anonymised_at'        => Time::now()->toDateTimeString(),
            ]);

            Events::trigger(self::ERASED_EVENT, $customerId, $formerEmail);
        });

        $customer = $this->customers->withDeleted()->find($customerId);
        assert($customer instanceof Customer);

        return $customer;
    }

    /**
     * @throws CustomerException
     */
    public function getCustomer(int $customerId): Customer
    {
        $customer = $this->customers->find($customerId);

        if (! $customer instanceof Customer) {
            throw CustomerException::forCustomerNotFound($customerId);
        }

        return $customer;
    }

    /**
     * A customer that may still be changed: existing and not anonymised.
     *
     * @throws CustomerException
     */
    private function getLiveCustomer(int $customerId): Customer
    {
        $customer = $this->getCustomer($customerId);

        if ($customer->isAnonymised()) {
            throw CustomerException::forAnonymised($customerId);
        }

        return $customer;
    }

    /**
     * @param array<string, mixed> $details
     *
     * @throws CustomerException
     */
    private function createForEmail(string $email, array $details): Customer
    {
        $row          = $this->onlyFields($details, [...self::DETAIL_FIELDS, CustomerModel::COUNTRY_FIELD]);
        $row['email'] = $email;

        return $this->getCustomer($this->insertCustomer($row));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws CustomerException
     */
    private function insertCustomer(array $row): int
    {
        $id = $this->customers->insert($row);

        if ($id === false) {
            throw CustomerException::forInvalidData($this->customers->errors());
        }

        return (int) $id;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws CustomerException
     */
    private function updateCustomer(int $customerId, array $row): void
    {
        if (! $this->customers->update($customerId, $row)) {
            throw CustomerException::forInvalidData($this->customers->errors());
        }
    }

    private function clearDefault(int $customerId, string $type): void
    {
        $this->addresses->where('customer_id', $customerId)
            ->where('type', $type)
            ->where('is_default', 1)
            ->set(['is_default' => 0])
            ->update();
    }

    /**
     * The EDITABLE_FIELDS of a customer as strings (null stays null).
     *
     * @return array<string, string|null>
     */
    private static function editableValues(Customer $customer): array
    {
        $fields = [];

        foreach (self::EDITABLE_FIELDS as $field) {
            $value          = $customer->{$field};
            $fields[$field] = $value === null ? null : (string) $value;
        }

        return $fields;
    }

    /**
     * Keeps only the given keys; blank strings become null.
     *
     * @param array<string, mixed> $data
     * @param list<string>         $fields
     *
     * @return array<string, mixed>
     */
    private function onlyFields(array $data, array $fields): array
    {
        $row = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value       = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            $row[$field] = $value === '' ? null : $value;
        }

        return $row;
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function transactional(callable $callback): mixed
    {
        $this->db->transBegin();

        try {
            $result = $callback();
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }
}
