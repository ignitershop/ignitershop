<?php

declare(strict_types=1);

namespace IgniterShop\Account\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Account\Exceptions\AccountException;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\StaffService;
use Throwable;

/**
 * GDPR erasure requested by the customer (art. 17).
 *
 * - The customer record is anonymised (CustomerService::anonymise): its row
 *   and id stay, so orders and invoices, which keep their own snapshot for
 *   the statutory period, still point at it.
 * - The Shield user is deleted for good, not soft-deleted: a soft-deleted
 *   row would keep the e-mail and password hash. Its identities, groups,
 *   permissions, remember-me tokens and carts go with it (ON DELETE
 *   CASCADE), and orders.user_id becomes NULL (ON DELETE SET NULL).
 * - Login attempts recorded for the user or their e-mail are deleted.
 *
 * Everything happens in one transaction. Fires `account.deleted` with the
 * former user id afterwards. A staff account is refused: it is deactivated by
 * another administrator in the admin (StaffService), which protects the
 * last superadmin and audits the change.
 *
 * eraseCustomer() is the same erasure started by staff for one customer
 * record.
 *
 * @internal
 */
final readonly class AccountDeletion
{
    private CustomerService $customerService;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(?CustomerService $customerService = null)
    {
        $this->customerService = $customerService ?? new CustomerService();
        $this->db              = db_connect();
    }

    /**
     * @throws AccountException for a staff account
     */
    public function delete(User $user): void
    {
        if (StaffService::isStaff($user)) {
            throw AccountException::forStaffDeletion();
        }

        $userId = (int) $user->id;
        $email  = (string) $user->getEmail();

        $this->db->transBegin();

        try {
            foreach ($this->customersOf($user) as $customer) {
                $this->customerService->anonymise((int) $customer->id);
            }

            $logins = $this->db->table(config('Auth')->tables['logins'])->where('user_id', $userId);

            if ($email !== '') {
                $logins->orWhere('identifier', $email);
            }

            $logins->delete();

            model(UserModel::class, false)->delete($userId, true);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        Events::trigger('account.deleted', $userId);
    }

    /**
     * GDPR erasure of a customer record by staff. Irreversible.
     *
     * A customer with an ordinary (customer) account loses the account as
     * well, exactly as with delete(); a staff account linked to the record
     * is kept, only the link goes. Fires `customer.anonymised` (customer
     * id, reason, whether the account was deleted) afterwards.
     *
     * @param string $reason Typed by staff, who are told to leave personal data out.
     *
     * @return bool Whether the linked account was deleted.
     */
    public function eraseCustomer(Customer $customer, string $reason): bool
    {
        $user           = $customer->user_id === null ? null : model(UserModel::class, false)->findById($customer->user_id);
        $accountDeleted = $user instanceof User && ! StaffService::isStaff($user);

        if ($accountDeleted) {
            // Anonymises every customer of the user (this one included) and
            // deletes the account, in one transaction.
            $this->delete($user);
        }

        // Not linked, a staff account, or a second customer record of the
        // user that delete() did not see: anonymise it directly.
        $this->customerService->anonymise((int) $customer->id);

        Events::trigger('customer.anonymised', (int) $customer->id, $reason, $accountDeleted);

        return $accountDeleted;
    }

    /**
     * The customers linked to the user, plus the guest customers with the
     * user's verified e-mail: it is the same person. Guest checkouts with an
     * account's e-mail get their own guest customer (OrderPlacementService),
     * so erasing the account erases those too.
     *
     * @return list<Customer>
     */
    private function customersOf(User $user): array
    {
        $model = model(CustomerModel::class, false);

        /** @var list<Customer> $customers */
        $customers = $model->where('user_id', (int) $user->id)->findAll();

        if ($customers === []) {
            $linked = $this->customerService->linkUser($user);

            if ($linked instanceof Customer) {
                $customers[] = $linked;
            }
        }

        $email = (string) $user->getEmail();

        if ($email !== '' && $user->isActivated()) {
            foreach ($model->guestsByEmail($email) as $guest) {
                $customers[] = $guest;
            }
        }

        return $customers;
    }
}
