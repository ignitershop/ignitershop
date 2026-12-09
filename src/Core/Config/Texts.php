<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Who may reword the platform's texts.
 *
 * The framework merges the language files of the same name from every
 * namespace (Language/<locale>/Returns.php, …), and a file read later wins
 * key by key. The order it reads them in is the order of the namespaces,
 * which for Composer packages is not something a package controls. The
 * namespaces listed here are therefore always read after all the others,
 * so their files replace single texts of the platform; only the
 * application's own app/Language comes after them.
 */
class Texts extends BaseConfig
{
    /**
     * Namespaces whose language files override the platform's, in the
     * order they are applied. A country pack appends its own from its
     * Registrar: `['overrides' => ['Acme\CountryPack']]`.
     *
     * @var list<string>
     */
    public array $overrides = [];
}
