<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Models;

use CodeIgniter\Model;
use IgniterShop\Customers\Entities\Customer;

class CustomerModel extends Model
{
    /**
     * Key of the billing country (ISO 3166-1 alpha-2) a caller may add to a
     * row so the business ids are validated in that country's format.
     */
    public const string COUNTRY_FIELD = 'billing_country_code';

    protected $table          = 'customers';
    protected $primaryKey     = 'id';
    protected $returnType     = Customer::class;
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'user_id',
        'email',
        'first_name',
        'last_name',
        'phone',
        'company_name',
        'company_id',
        'tax_id',
        'vat_id',
        'marketing_consent_at',
        'anonymised_at',
    ];

    /**
     * The business ids are checked in the format of the customer's billing
     * country. `billing_country_code` is not a column: a caller that knows
     * the country passes it along with the row (see COUNTRY_FIELD), it is
     * read by the rules and then dropped with the other fields that are
     * not allowed. Without it the generic format applies.
     */
    protected $validationRules = [
        'user_id'              => 'permit_empty|is_natural_no_zero',
        'email'                => ['label' => 'Customers.fields.email', 'rules' => 'required|valid_email|max_length[254]'],
        'first_name'           => ['label' => 'Customers.fields.first_name', 'rules' => 'permit_empty|string|max_length[100]'],
        'last_name'            => ['label' => 'Customers.fields.last_name', 'rules' => 'permit_empty|string|max_length[100]'],
        'phone'                => ['label' => 'Customers.fields.phone', 'rules' => 'permit_empty|string|max_length[32]'],
        'company_name'         => ['label' => 'Customers.fields.company_name', 'rules' => 'permit_empty|string|max_length[255]'],
        'company_id'           => ['label' => 'Customers.fields.company_id', 'rules' => 'permit_empty|valid_company_id[' . self::COUNTRY_FIELD . ']'],
        'tax_id'               => ['label' => 'Customers.fields.tax_id', 'rules' => 'permit_empty|valid_tax_id[' . self::COUNTRY_FIELD . ']'],
        'vat_id'               => ['label' => 'Customers.fields.vat_id', 'rules' => 'permit_empty|valid_vat_id[' . self::COUNTRY_FIELD . ']'],
        'marketing_consent_at' => 'permit_empty|valid_date',
        'anonymised_at'        => 'permit_empty|valid_date',
    ];

    /**
     * The live (not deleted, not anonymised) customer with this e-mail.
     */
    public function findByEmail(string $email): ?Customer
    {
        return $this->where('email', self::normaliseEmail($email))
            ->where('anonymised_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * The live guest customer (no linked account) with this e-mail.
     */
    public function findGuestByEmail(string $email): ?Customer
    {
        return $this->where('email', self::normaliseEmail($email))
            ->where('user_id')
            ->where('anonymised_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Every live guest customer (no linked account) with this e-mail.
     *
     * @return list<Customer>
     */
    public function guestsByEmail(string $email): array
    {
        /** @var list<Customer> $customers */
        $customers = $this->where('email', self::normaliseEmail($email))
            ->where('user_id')
            ->where('anonymised_at')
            ->orderBy('id')
            ->findAll();

        return $customers;
    }

    public function findByUserId(int $userId): ?Customer
    {
        return $this->where('user_id', $userId)
            ->orderBy('id')
            ->first();
    }

    /**
     * One page of customers for the admin list, newest first.
     *
     * Every word of `q` has to match the first or last name, e-mail,
     * company name or company ID, so "jana novak" finds Jana Nováková.
     * `account`, `consent` and `anonymised` are 'yes', 'no' or '' (any).
     *
     * @param array{q?: string, account?: string, consent?: string, anonymised?: string} $filters
     *
     * @return array{customers: list<Customer>, total: int}
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        foreach (preg_split('/\s+/u', trim($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $this->groupStart()
                ->like('first_name', $word)
                ->orLike('last_name', $word)
                ->orLike('email', mb_strtolower($word))
                ->orLike('company_name', $word)
                ->orLike('company_id', $word, 'after')
                ->groupEnd();
        }

        $this->whereFlag('user_id', $filters['account'] ?? '');
        $this->whereFlag('marketing_consent_at', $filters['consent'] ?? '');
        $this->whereFlag('anonymised_at', $filters['anonymised'] ?? '');

        $total = $this->countAllResults(false);

        /** @var list<Customer> $customers */
        $customers = $this->orderBy('id', 'DESC')->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['customers' => $customers, 'total' => $total];
    }

    public static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * 'yes': the column is set, 'no': it is NULL, anything else: no filter.
     */
    private function whereFlag(string $column, string $value): void
    {
        if ($value === 'yes') {
            $this->where($column . ' IS NOT NULL');
        } elseif ($value === 'no') {
            $this->where($column);
        }
    }
}
