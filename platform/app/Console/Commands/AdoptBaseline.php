<?php

namespace App\Console\Commands;

use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Records the baseline migration as already run on a database that already
 * holds the legacy schema, so Laravel never tries to (re)create its tables.
 * The only writes are the Laravel-owned `migrations` table and its one row.
 */
class AdoptBaseline extends Command
{
    public const BASELINE = '0001_01_01_000000_adopt_existing_schema';

    /** Tables that must exist before a database can be adopted. */
    private const REQUIRED_TABLES = ['organizations', 'users', 'products', 'sales', 'stock_movements', 'schema_migrations'];

    protected $signature = 'umucyo:adopt-baseline {--database= : The connection to adopt}';

    protected $description = 'Record the baseline as run on an existing copy of the legacy schema (no table is created or changed)';

    public function handle(): int
    {
        $connection = $this->option('database') ?: config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (! AppServiceProvider::isSetupDatabase($database, config('database.server_database'))) {
            $this->error("Refused: only umucyo_dev, a *_test database or the server database (DB_SERVER_DATABASE) may be adopted, not '{$database}'.");

            return self::FAILURE;
        }

        $db = DB::connection($connection);
        $schema = $db->getSchemaBuilder();
        $missing = array_values(array_filter(self::REQUIRED_TABLES, fn (string $t): bool => ! $schema->hasTable($t)));
        if ($missing !== []) {
            $this->error('Refused: not a legacy schema, missing '.implode(', ', $missing).'.');

            return self::FAILURE;
        }

        $legacy = $db->table('schema_migrations')->where('migration', 'like', '%003_tenant_constraints%')->exists();
        if (! $legacy) {
            $this->error('Refused: legacy migration 003 is not recorded; adopt only the constrained schema (D-023).');

            return self::FAILURE;
        }

        if (! $schema->hasTable('migrations')) {
            $this->call('migrate:install', ['--database' => $connection]);
        }

        if ($db->table('migrations')->where('migration', self::BASELINE)->exists()) {
            $this->info("'{$database}' is already adopted.");

            return self::SUCCESS;
        }

        $db->table('migrations')->insert(['migration' => self::BASELINE, 'batch' => 1]);
        $this->info("Adopted '{$database}': baseline recorded as run; no table was created or changed.");

        return self::SUCCESS;
    }
}
