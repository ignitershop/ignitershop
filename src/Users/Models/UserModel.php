<?php

declare(strict_types=1);

namespace IgniterShop\Users\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel as ShieldUserModel;
use Faker\Generator;
use IgniterShop\Core\Config\Dev;
use IgniterShop\Users\Config\AuthGroups;

class UserModel extends ShieldUserModel
{
    /**
     * A user for the test Fabricator. The fake() helper builds a new Faker
     * for every call, so Shield's unique() username only holds within one
     * call and two users in one test can collide; a random suffix keeps
     * them apart.
     */
    public function fake(Generator &$faker): User
    {
        $user           = parent::fake($faker);
        $user->username = substr((string) $user->username, 0, 17) . '.' . bin2hex(random_bytes(6));

        return $user;
    }

    /**
     * The dev users (Dev::$users) on the development host (Dev::$host), in
     * id order: an account with exactly `<name>@<host>` (or `<name>@<host>.test` when that is not
     * a valid address, see Dev::email()) as its e-mail that is in one of that
     * name's dev groups. Any other account on the host,
     * such as a customer who registered there, is not one.
     *
     * @return list<User>
     */
    public function findDevUsers(): array
    {
        $dev = config(Dev::class);

        if ($dev->host === '' || $dev->users === []) {
            return [];
        }

        $groups = [];

        foreach ($dev->users as $username => $names) {
            $groups[strtolower($dev->email($username))] = $names;
        }

        $identities = $this->tables['identities'];

        $users = $this
            ->select($this->table . '.*')
            ->join($identities, $identities . '.user_id = ' . $this->table . '.id')
            ->where($identities . '.type', Session::ID_TYPE_EMAIL_PASSWORD)
            ->whereIn($identities . '.secret', array_keys($groups))
            ->orderBy($this->table . '.id')
            ->findAll();

        return array_values(array_filter(
            $users,
            static fn (User $user): bool => $user->inGroup(...$groups[strtolower((string) $user->email)] ?? []),
        ));
    }

    /**
     * Members of any of the groups, banned ones included, in id order,
     * with their identities and groups loaded.
     *
     * @param list<string> $groups
     *
     * @return list<User>
     */
    public function findInGroups(array $groups): array
    {
        $groupsUsers = $this->tables['groups_users'];

        return $this
            ->withIdentities()
            ->withGroups()
            ->select($this->table . '.*')
            ->join($groupsUsers, $groupsUsers . '.user_id = ' . $this->table . '.id')
            ->whereIn($groupsUsers . '.group', $groups)
            ->groupBy($this->table . '.id')
            ->orderBy($this->table . '.id')
            ->findAll();
    }

    /**
     * Members of the group who are neither banned nor deleted.
     */
    public function countActiveInGroup(string $group): int
    {
        $groupsUsers = $this->tables['groups_users'];

        return $this->builder()
            ->join($groupsUsers, $groupsUsers . '.user_id = ' . $this->table . '.id')
            ->where($groupsUsers . '.group', $group)
            ->where($this->table . '.deleted_at')
            ->groupStart()
            ->where($this->table . '.status')
            ->orWhere($this->table . '.status !=', 'banned')
            ->groupEnd()
            ->countAllResults();
    }

    /**
     * Ids of accounts that were never activated and were created before the
     * cutoff, in id order. Staff accounts and accounts with an order are
     * left out. Soft-deleted accounts are included: they are deleted for
     * good like the others, as nothing else would remove them.
     *
     * @return list<int>
     */
    public function findInactiveIds(string $cutoff): array
    {
        $rows = $this->inactive()
            ->select('id')
            ->where('created_at <', $cutoff)
            ->orderBy('id')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * Deletes the accounts for good, with their identities and groups
     * (foreign keys) and their login records, in chunks. Each delete checks
     * again that the account is still not activated, not staff and without
     * an order, so one that changed since findInactiveIds() stays. Returns
     * the ids deleted.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function deleteInactive(array $ids, int $chunk = 500): array
    {
        $deleted = [];

        foreach (array_chunk($ids, max(1, $chunk)) as $part) {
            $emails = $this->emailsOf($part);

            $this->inactive()->whereIn('id', $part)->delete();

            $left = array_map(
                static fn (array $row): int => (int) $row['id'],
                $this->builder()->select('id')->whereIn('id', $part)->get()->getResultArray(),
            );
            $gone = array_values(array_diff($part, $left));

            if ($gone === []) {
                continue;
            }

            $logins     = $this->db->table($this->tables['logins'])->whereIn('user_id', $gone);
            $goneEmails = array_values(array_intersect_key($emails, array_flip($gone)));

            if ($goneEmails !== []) {
                $logins->orWhereIn('identifier', $goneEmails);
            }

            $logins->delete();

            $deleted = [...$deleted, ...$gone];
        }

        return $deleted;
    }

    /**
     * Accounts never activated, other than staff and accounts with an order.
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function inactive(): BaseBuilder
    {
        $groupsUsers = $this->tables['groups_users'];

        return $this->db->table($this->table)
            ->where('active', 0)
            ->whereNotIn('id', static fn (BaseBuilder $staff): BaseBuilder => $staff->select('user_id')->from($groupsUsers)->whereIn('group', AuthGroups::STAFF_GROUPS))
            ->whereNotIn('id', static fn (BaseBuilder $orders): BaseBuilder => $orders->select('user_id')->from('orders')->where('user_id IS NOT NULL'));
    }

    /**
     * The e-mail addresses of the users, by user id.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private function emailsOf(array $ids): array
    {
        $rows = $this->db->table($this->tables['identities'])
            ->select('user_id, secret')
            ->whereIn('user_id', $ids)
            ->where('type', Session::ID_TYPE_EMAIL_PASSWORD)
            ->get()
            ->getResultArray();

        $emails = [];

        foreach ($rows as $row) {
            $emails[(int) $row['user_id']] = (string) $row['secret'];
        }

        return $emails;
    }
}
