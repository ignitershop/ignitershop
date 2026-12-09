<?php

declare(strict_types=1);

namespace IgniterShop\Search\Enums;

/**
 * How a SearchFilter compares an attribute of the indexed documents.
 */
enum FilterOperator: string
{
    /**
     * The attribute equals the value; for a list attribute (e.g.
     * `category_ids`), the list contains it.
     */
    case Equals = '=';

    /**
     * The attribute equals one of the values (OR).
     */
    case In = 'in';

    case AtLeast = '>=';
    case AtMost  = '<=';
}
