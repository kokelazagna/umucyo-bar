<?php

namespace App\Models;

use App\Support\Database\GuardedBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for every model on the adopted legacy schema (B2).
 *
 * Conventions (B1 review §10, DATABASE_ADOPTION_PLAN.md):
 * - explicit `$table`, explicit `$fillable` (never `organization_id`, never `$guarded = []`);
 * - money `decimal:2`, costs `decimal:4` (strings, never float), quantities `integer`;
 * - enum columns cast to the PHP enums in `App\Enums`;
 * - timestamps set per table, because the legacy columns differ;
 * - models never change the schema.
 */
abstract class BaseModel extends Model
{
    public function newEloquentBuilder($query): GuardedBuilder
    {
        return new GuardedBuilder($query);
    }

    /**
     * A single-row insert from save()/create(). It runs after the creating
     * events (organization hook), so it bypasses the bulk-insert refusal in
     * GuardedBuilder, which is meant only for raw inserts that skip those events.
     */
    protected function insertAndSetId(Builder $query, $attributes)
    {
        $id = $query->toBase()->insertGetId($attributes, $keyName = $this->getKeyName());

        $this->setAttribute($keyName, $id);
    }
}
