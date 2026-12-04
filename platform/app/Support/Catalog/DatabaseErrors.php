<?php

namespace App\Support\Catalog;

use Illuminate\Database\QueryException;

/** Reads MariaDB error codes from a QueryException (the legacy product_error_message equivalent). */
final class DatabaseErrors
{
    /** A UNIQUE key rejected the row; optionally only when the message names $key. */
    public static function isDuplicate(QueryException $e, ?string $key = null): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062
            && ($key === null || str_contains($e->getMessage(), $key));
    }

    /** The row is still referenced by a foreign key (ON DELETE RESTRICT). */
    public static function isReferenced(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1451;
    }
}
