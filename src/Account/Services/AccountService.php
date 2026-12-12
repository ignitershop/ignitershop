<?php

declare(strict_types=1);

namespace IgniterShop\Account\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Account\Exceptions\AccountException;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Exceptions\CustomerException;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Users\Services\StaffService;
use Throwable;

/**
 * The signed-in user's side of the Customers and Orders domains.
 *
 * Every lookup is scoped to the user's own customer (or user id): an
 * address or order of somebody else is reported as "not found".
 *
 * @internal
 */
final readonly class AccountService
{
    /**
     * Profile fields the customer may change. The e-mail is the login and
     * is not one of them.
     */
    public const array PROFILE_FIELDS = ['first_name', 'last_name', 'phone', 'company_name', 'company_id', 'tax_id', 'vat_id'];

    /**
     * Address fields that may change on an existing address. The type does
     * not change: a billing address stays a billing address.
     */
    public const array ADDRESS_UPDATE_FIELDS = ['name', 'company', 'street', 'city', 'zip', 'country_code', 'phone'];

    private CustomerService $customerService;
    private CustomerModel $customers;
    private CustomerAddressModel $addresses;
    private OrderModel $orders;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(?CustomerService $customerService = null)
    {
        $this->customerService = $customerService ?? new CustomerService();
        $this->customers       = model(CustomerModel::class, false);
        $this->addresses       = model(CustomerAddressModel::class, false);
        $this->orders          = model(OrderModel::class, false);
        $this->db              = db_connect();
    }

    /**
     * The user's customer record. One is linked on login; a user who never
     * bought gets one here, with the account's (verified) e-mail. A staff
     * account gets none: staff and customer accounts are kept apart.
     *
     * @throws AccountException When the user cannot have one (not activated,
     *                          the e-mail is not a valid customer address, or it
     *                          belongs to another account's customer).
     */
    public function customerFor(User $user): Customer
    {
        $customer = $this->customerService->linkUser($user);
        $email    = (string) $user->getEmail();

        if (! $customer instanceof Customer && $user->isActivated() && $email !== '' && ! StaffService::isStaff($user)) {
            try {
                $this->customerService->findOrCreateForEmail($email);
            } catch (CustomerException $e) {
                // An address the customer records do not accept
                log_message('warning', 'Account: no customer for user {id}: {message}', ['id' => $user->id, 'message' => $e->getMessage()]);

                throw AccountException::forNoCustomer();
            }

            $customer = $this->customerService->linkUser($user);
        }

        if (! $customer instanceof Customer || $customer->isAnonymised()) {
            throw AccountException::forNoCustomer();
        }

        return $customer;
    }

    /**
     * @param array<string, string> $data Only PROFILE_FIELDS are used; blank values become null.
     *
     * @throws CustomerException
     */
    public function updateProfile(Customer $customer, array $data): Customer
    {
        $row = $this->onlyFields($data, self::PROFILE_FIELDS);

        // The business ids are checked in the format of the billing country.
        if ($row !== []) {
            $row[CustomerModel::COUNTRY_FIELD] = $this->customerService->billingCountry((int) $customer->id);
        }

        if ($row !== [] && ! $this->customers->update($customer->id, $row)) {
            throw CustomerException::forInvalidData($this->customers->errors());
        }

        return $this->customerService->getCustomer((int) $customer->id);
    }

    /**
     * The customer's address, or null when it is not theirs.
     */
    public function findAddress(Customer $customer, int $addressId): ?CustomerAddress
    {
        $address = $this->addresses->where('customer_id', $customer->id)->find($addressId);

        return $address instanceof CustomerAddress ? $address : null;
    }

    /**
     * @param array<string, string> $data Only ADDRESS_UPDATE_FIELDS are used.
     *
     * @throws CustomerException
     */
    public function updateAddress(Customer $customer, CustomerAddress $address, array $data, bool $makeDefault): void
    {
        $this->assertOwns($customer, $address);

        $row = $this->onlyFields($data, self::ADDRESS_UPDATE_FIELDS);

        if ($row !== [] && ! $this->addresses->update($address->id, $row)) {
            throw CustomerException::forInvalidData($this->addresses->errors());
        }

        if ($makeDefault && ! $address->is_default) {
            $this->customerService->setDefaultAddress((int) $customer->id, (int) $address->id);
        }
    }

    /**
     * Deletes the address. When it was the default of its type, the oldest
     * remaining address of that type takes over.
     *
     * @throws CustomerException
     */
    public function deleteAddress(Customer $customer, CustomerAddress $address): void
    {
        $this->assertOwns($customer, $address);

        $this->db->transBegin();

        try {
            $this->addresses->where('customer_id', $customer->id)->delete($address->id);

            if ($address->is_default) {
                $next = $this->addresses->forCustomer((int) $customer->id, $address->type)[0] ?? null;

                if ($next instanceof CustomerAddress) {
                    $this->customerService->setDefaultAddress((int) $customer->id, (int) $next->id);
                }
            }

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * One page of the customer's orders, newest first. An order is theirs
     * when it was placed by the user or for the customer (a guest order made
     * with the same e-mail before the account existed).
     *
     * @return array{orders: list<Order>, total: int}
     */
    public function orders(Customer $customer, User $user, int $page, int $perPage): array
    {
        $this->scopeOrders($customer, $user);
        $total = $this->orders->countAllResults(false);

        /** @var list<Order> $orders */
        $orders = $this->orders->orderBy('placed_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['orders' => $orders, 'total' => $total];
    }

    /**
     * All of the customer's orders, oldest first. Without a user (a guest,
     * looked up by staff) only the orders placed for the customer.
     *
     * @return list<Order>
     */
    public function allOrders(Customer $customer, ?User $user): array
    {
        $this->scopeOrders($customer, $user);

        /** @var list<Order> $orders */
        $orders = $this->orders->orderBy('placed_at')->orderBy('id')->findAll();

        return $orders;
    }

    /**
     * The order with this public id, or null when it is not the customer's.
     */
    public function findOrder(Customer $customer, User $user, string $publicId): ?Order
    {
        $order = $this->orders->findByPublicId($publicId);

        if (! $order instanceof Order) {
            return null;
        }

        return $order->belongsToUser((int) $user->id) || $order->customer_id === (int) $customer->id ? $order : null;
    }

    private function scopeOrders(Customer $customer, ?User $user): void
    {
        if (! $user instanceof User) {
            $this->orders->where('customer_id', (int) $customer->id);

            return;
        }

        $this->orders->groupStart()
            ->where('user_id', (int) $user->id)
            ->orWhere('customer_id', (int) $customer->id)
            ->groupEnd();
    }

    /**
     * @throws CustomerException
     */
    private function assertOwns(Customer $customer, CustomerAddress $address): void
    {
        if ($address->customer_id !== (int) $customer->id) {
            throw CustomerException::forAddressNotFound((int) $address->id, (int) $customer->id);
        }
    }

    /**
     * Keeps only the given keys, trimmed; blank strings become null.
     *
     * @param array<string, string> $data
     * @param list<string>          $fields
     *
     * @return array<string, string|null>
     */
    private function onlyFields(array $data, array $fields): array
    {
        $row = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value       = trim($data[$field]);
            $row[$field] = $value === '' ? null : $value;
        }

        return $row;
    }
}
