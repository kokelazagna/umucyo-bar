<?php

namespace Tests\Feature\Models;

use App\Models\Membership;
use App\Models\OrganizationSubscription;
use App\Models\PlatformInvoice;
use App\Models\User;
use App\Support\Tenancy\BelongsToOrganization;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Meta-tests: the models must match the adopted schema exactly, read from
 * information_schema of the test copy (same schema as the live DB, B1 dump).
 */
class SchemaMappingTest extends TestCase
{
    /** Tables that deliberately have no model. */
    private const NO_MODEL = ['schema_migrations', 'migrations', 'password_reset_tokens']; // reset tokens: hashes read only by PasswordResetController (B13)

    /** @return array<string, class-string<Model>> table => model */
    private function models(): array
    {
        $map = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if ((new ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $table = (new $class)->getTable();
            $this->assertArrayNotHasKey($table, $map, "Two models map to {$table}.");
            $map[$table] = $class;
        }

        return $map;
    }

    private function columns(): array
    {
        $rows = DB::select('SELECT TABLE_NAME t, COLUMN_NAME c, DATA_TYPE d, COLUMN_TYPE ct, NUMERIC_SCALE s FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION');
        $out = [];
        foreach ($rows as $r) {
            $out[$r->t][$r->c] = $r;
        }

        return $out;
    }

    public function test_every_table_has_exactly_one_model(): void
    {
        $tables = array_diff(array_keys($this->columns()), self::NO_MODEL);
        $models = $this->models();

        sort($tables);
        $mapped = array_keys($models);
        sort($mapped);
        $this->assertSame($tables, $mapped);
        $this->assertCount(45, $models, '31 legacy tables minus schema_migrations, plus organization_user and platform_admins (B3), plus user_preferences, plans and organization_subscriptions (B13), plus waiter_assignments (D-105), plus platform_invoices, platform_invoice_lines, platform_invoice_payments (D-115), plus the authenticator, backup code, password reset and settings tables of the platform (D-120), plus terms_acceptances (D-129) and organization_profiles (D-143).');
    }

    public function test_every_foreign_key_has_a_matching_belongs_to_relationship(): void
    {
        $models = $this->models();
        $fks = DB::select('SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME rt, REFERENCED_COLUMN_NAME rc FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
        $this->assertCount(105, $fks, '76 legacy FKs + 4 on organization_user + 1 on platform_admins (B3) + 1 on user_preferences + 3 on organization_subscriptions (B13) + 5 on waiter_assignments (D-105) + 4 on platform_invoices, 1 on platform_invoice_lines, 3 on platform_invoice_payments (D-115) + 4 on the platform security and settings tables (D-120) + 2 on terms_acceptances (D-129) + 1 on organization_profiles (D-143).');

        foreach ($fks as $fk) {
            $model = new $models[$fk->t];
            $found = false;
            foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $method->getReturnType();
                if (! $type instanceof ReflectionNamedType || $type->getName() !== BelongsTo::class || $method->getNumberOfParameters() > 0) {
                    continue;
                }
                $relation = $model->{$method->getName()}();
                if ($relation->getForeignKeyName() === $fk->c && $relation->getRelated()->getTable() === $fk->rt && $relation->getOwnerKeyName() === $fk->rc) {
                    $found = true;
                    break;
                }
            }
            $this->assertTrue($found, "No BelongsTo for {$fk->t}.{$fk->c} → {$fk->rt}.{$fk->rc} on ".$models[$fk->t]);
        }
    }

    public function test_enum_decimal_and_boolean_casts_match_the_columns(): void
    {
        $enumColumns = 0;
        foreach ($this->models() as $table => $class) {
            $model = new $class;
            $casts = $model->getCasts();
            foreach ($this->columns()[$table] as $column => $col) {
                $where = "{$table}.{$column}";
                if ($col->d === 'enum') {
                    $enumColumns++;
                    $this->assertArrayHasKey($column, $casts, "{$where} has no enum cast.");
                    $this->assertTrue(is_subclass_of($casts[$column], BackedEnum::class), "{$where} is not cast to a backed enum.");
                    preg_match_all("/'([^']*)'/", $col->ct, $m);
                    $this->assertSame($m[1], array_map(fn ($c) => $c->value, $casts[$column]::cases()), "{$where}: enum values differ from the schema.");
                } elseif ($col->d === 'decimal') {
                    $this->assertSame('decimal:'.$col->s, $casts[$column] ?? null, "{$where} must be cast decimal:{$col->s} (string, never float).");
                } elseif ($col->ct === 'tinyint(1)') {
                    $this->assertSame('boolean', $casts[$column] ?? null, "{$where} must be boolean.");
                }
            }
        }
        $this->assertSame(36, $enumColumns, '26 legacy enum columns + organization_user.status + platform_admins.status + plans.status, organization_subscriptions.status, user_preferences.theme (B13) + platform_invoices.period, .status, platform_invoice_lines.kind, platform_invoice_payments.method, .status (D-115).');
    }

    public function test_quantity_columns_are_integers(): void
    {
        $quantities = ['quantity', 'base_quantity', 'quantity_in_stock', 'quantity_change', 'balance_after', 'min_stock', 'conversion_factor', 'conversion_factor_snapshot'];
        foreach ($this->models() as $table => $class) {
            $casts = (new $class)->getCasts();
            foreach (array_intersect($quantities, array_keys($this->columns()[$table])) as $column) {
                $this->assertSame('integer', $casts[$column] ?? null, "{$table}.{$column} must be cast integer.");
            }
        }
    }

    public function test_fillable_is_explicit_real_and_never_contains_organization_or_keys(): void
    {
        foreach ($this->models() as $table => $class) {
            $model = new $class;
            $fillable = $model->getFillable();
            $this->assertNotEmpty($fillable, "{$class} must list its fillable columns.");
            $this->assertNotSame([], $model->getGuarded(), "{$class} must not use \$guarded = [].");
            foreach (['organization_id', 'id', 'created_at', 'updated_at'] as $never) {
                $this->assertNotContains($never, $fillable, "{$class} must not mass-assign {$never}.");
            }
            foreach ($fillable as $column) {
                $this->assertArrayHasKey($column, $this->columns()[$table], "{$class}: fillable {$column} is not a column of {$table}.");
            }
        }
    }

    public function test_tenant_tables_use_the_organization_scope(): void
    {
        $tenant = 0;
        foreach ($this->models() as $table => $class) {
            $hasColumn = array_key_exists('organization_id', $this->columns()[$table]);
            $usesTrait = in_array(BelongsToOrganization::class, class_uses_recursive($class), true);
            if (in_array($class, [User::class, Membership::class], true)) {
                $this->assertFalse($usesTrait, "{$class} is read before a tenant context exists (B3 login and membership selection).");

                continue;
            }
            if ($class === OrganizationSubscription::class || $class === PlatformInvoice::class) {
                $this->assertFalse($usesTrait, 'Written by SUPER_ADMIN without a tenant context; tenant reads filter on the session organization (B13).');

                continue;
            }
            $this->assertSame($hasColumn, $usesTrait, "{$class}: organization_id column and BelongsToOrganization must go together.");
            $tenant += (int) $usesTrait;
        }
        $this->assertSame(24, $tenant, '22 legacy tables carry organization_id (users and organization_user are handled by membership, B3), plus waiter_assignments (D-105), terms_acceptances (D-129) and organization_profiles (D-143).');
    }

    public function test_timestamps_match_the_legacy_columns(): void
    {
        foreach ($this->models() as $table => $class) {
            $model = new $class;
            $cols = $this->columns()[$table];
            if ($model->usesTimestamps()) {
                $this->assertArrayHasKey($model->getCreatedAtColumn(), $cols, "{$class} writes a missing created_at.");
                $updated = $model->getUpdatedAtColumn();
                $this->assertSame(array_key_exists('updated_at', $cols), $updated !== null, "{$class}: UPDATED_AT must match the table.");
            } else {
                $this->assertFalse(array_key_exists('created_at', $cols) && array_key_exists('updated_at', $cols), "{$class} disables timestamps the table has.");
            }
        }
    }
}
