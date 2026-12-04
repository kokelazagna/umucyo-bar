<?php

namespace App\Support\Tenancy;

use RuntimeException;

/** A write would cross or change an organization boundary. */
class TenantViolation extends RuntimeException {}
