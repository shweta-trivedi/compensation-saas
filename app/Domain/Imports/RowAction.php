<?php

namespace App\Domain\Imports;

/**
 * What the import will do / did with one row.
 */
enum RowAction: string
{
    case Create = 'create';
    case Update = 'update';
    case Unchanged = 'unchanged';
    case Skip = 'skip';          // row has errors
}
