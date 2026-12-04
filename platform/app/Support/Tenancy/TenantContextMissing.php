<?php

namespace App\Support\Tenancy;

use RuntimeException;

/** A tenant-owned table was used without an organization context. */
class TenantContextMissing extends RuntimeException
{
    public function __construct(string $message = 'No organization context is set; tenant data cannot be read or written.')
    {
        parent::__construct($message);
    }
}
