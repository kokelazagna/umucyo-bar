<?php

namespace App\Support\Database;

use App\Exceptions\ImmutableRecordException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Tenancy\BelongsToOrganization;
use App\Support\Tenancy\TenantViolation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Closes the bulk paths that skip model events:
 * - update/increment/decrement on append-only models;
 * - delete on append-only and no-delete models;
 * - raw bulk inserts/upserts on tenant models (they would skip the
 *   organization hook); use create() instead;
 * - truncate on any model (CLAUDE.md §6).
 *
 * `DB::table()` is not covered: code review forbids it for these tables.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class GuardedBuilder extends Builder
{
    private function uses(string $trait): bool
    {
        return in_array($trait, class_uses_recursive($this->model), true);
    }

    private function refuse(string $what): never
    {
        throw new ImmutableRecordException(class_basename($this->model)." records: bulk {$what} is not allowed.");
    }

    private function refuseIfAppendOnly(string $what): void
    {
        if ($this->uses(AppendOnly::class)) {
            $this->refuse($what);
        }
    }

    private function refuseIfTenant(string $what): void
    {
        if ($this->uses(BelongsToOrganization::class)) {
            throw new TenantViolation('Refused: '.class_basename($this->model)." bulk {$what} would skip the organization check; use create().");
        }
    }

    public function update(array $values)
    {
        $this->refuseIfAppendOnly('update');

        return parent::update($values);
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->refuseIfAppendOnly('increment');

        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->refuseIfAppendOnly('decrement');

        return parent::decrement($column, $amount, $extra);
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        $this->refuseIfAppendOnly('increment');

        return parent::incrementEach($columns, $extra);
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        $this->refuseIfAppendOnly('decrement');

        return parent::decrementEach($columns, $extra);
    }

    public function delete()
    {
        if ($this->uses(AppendOnly::class) || $this->uses(PreventsDeletion::class)) {
            $this->refuse('delete');
        }

        return parent::delete();
    }

    public function forceDelete()
    {
        return $this->delete();
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        $this->refuseIfTenant('upsert');
        $this->refuseIfAppendOnly('upsert');

        return parent::upsert($values, $uniqueBy, $update);
    }

    public function insert(array $values): bool
    {
        $this->refuseIfTenant('insert');

        return $this->toBase()->insert($values);
    }

    public function insertGetId(array $values, $sequence = null): int|string
    {
        $this->refuseIfTenant('insert');

        return $this->toBase()->insertGetId($values, $sequence);
    }

    public function insertOrIgnore(array $values): int
    {
        $this->refuseIfTenant('insert');

        return $this->toBase()->insertOrIgnore($values);
    }

    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        $this->refuseIfTenant('insert');

        return $this->toBase()->insertOrIgnoreReturning($values, $returning, $uniqueBy);
    }

    public function insertUsing(array $columns, $query): int
    {
        $this->refuseIfTenant('insert');

        return $this->toBase()->insertUsing($columns, $query);
    }

    public function insertOrIgnoreUsing(array $columns, $query): int
    {
        $this->refuseIfTenant('insert');

        return $this->toBase()->insertOrIgnoreUsing($columns, $query);
    }

    public function truncate(): never
    {
        $this->refuse('truncate');
    }
}
