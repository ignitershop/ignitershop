<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * CSV export and import of the admin product list
 * (IgniterShop\Catalog\Services\ProductCsvExport, ProductCsvImport).
 * Overridable in .env with the prefix `productcsv.`.
 */
class ProductCsv extends BaseConfig
{
    /**
     * Column separator of the export. ";" is what Excel expects where the
     * decimal separator is a comma. The import reads ";" and "," alike.
     */
    public string $delimiter = ';';

    /**
     * Largest file the import accepts, in bytes.
     */
    public int $maxBytes = 2 * 1024 * 1024;

    /**
     * Most data rows (variants) the import accepts in one file.
     */
    public int $maxRows = 5000;

    /**
     * Where an uploaded file waits between the preview and applying it.
     */
    public string $uploadPath = WRITEPATH . 'uploads/product-csv/';
}
