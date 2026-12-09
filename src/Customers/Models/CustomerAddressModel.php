<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Models;

use CodeIgniter\Model;
use IgniterShop\Customers\Entities\CustomerAddress;

class CustomerAddressModel extends Model
{
    protected $table         = 'customer_addresses';
    protected $primaryKey    = 'id';
    protected $returnType    = CustomerAddress::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'customer_id',
        'type',
        'name',
        'company',
        'street',
        'city',
        'zip',
        'country_code',
        'phone',
        'is_default',
    ];
    protected $validationRules = [
        'customer_id'  => 'required|is_natural_no_zero',
        'type'         => ['label' => 'Customers.fields.type', 'rules' => 'required|in_list[billing,shipping]'],
        'name'         => ['label' => 'Customers.fields.name', 'rules' => 'required|string|max_length[255]'],
        'company'      => ['label' => 'Customers.fields.company', 'rules' => 'permit_empty|string|max_length[255]'],
        'street'       => ['label' => 'Customers.fields.street', 'rules' => 'required|string|max_length[255]'],
        'city'         => ['label' => 'Customers.fields.city', 'rules' => 'required|string|max_length[100]'],
        'zip'          => ['label' => 'Customers.fields.zip', 'rules' => 'required|valid_zip[country_code]'],
        'country_code' => ['label' => 'Customers.fields.country_code', 'rules' => 'required|valid_country_code'],
        'phone'        => ['label' => 'Customers.fields.phone', 'rules' => 'permit_empty|string|max_length[32]'],
        'is_default'   => 'permit_empty|in_list[0,1]',
    ];

    /**
     * @return list<CustomerAddress>
     */
    public function forCustomer(int $customerId, ?string $type = null): array
    {
        $this->where('customer_id', $customerId);

        if ($type !== null) {
            $this->where('type', $type);
        }

        return $this->orderBy('is_default', 'DESC')->orderBy('id')->findAll();
    }

    public function findDefault(int $customerId, string $type): ?CustomerAddress
    {
        return $this->where('customer_id', $customerId)
            ->where('type', $type)
            ->where('is_default', 1)
            ->first();
    }
}
