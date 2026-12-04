<?php

namespace App\Exceptions;

use LogicException;

/** A ledger or financial record was about to be changed or deleted. */
class ImmutableRecordException extends LogicException {}
