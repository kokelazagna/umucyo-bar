<?php

namespace App\Actions\Inventory;

use App\Support\Catalog\DatabaseErrors;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Legacy product_service.php `product_error_message`: database errors as user messages. */
final class ProductErrors
{
    public static function fromDatabase(QueryException $e): Throwable
    {
        if (DatabaseErrors::isDuplicate($e, 'barcode')) {
            return ValidationException::withMessages(['barcode' => 'This barcode is already used by another product.']);
        }
        if (DatabaseErrors::isDuplicate($e, 'uq_product_unit')) {
            return ValidationException::withMessages(['units' => 'Each selling unit can be listed only once per product.']);
        }

        return $e;
    }
}
