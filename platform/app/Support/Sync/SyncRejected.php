<?php

namespace App\Support\Sync;

use RuntimeException;

/**
 * A queued offline action refused by an offline rule (legacy sync_run_action
 * RuntimeException): the item answers `rejected` with this message.
 */
final class SyncRejected extends RuntimeException {}
