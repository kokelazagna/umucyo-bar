<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * For update requests: an id that is unknown or belongs to another
 * organization answers 404 BEFORE validation, so the response never depends
 * on another organization's data. The lookup uses the tenant-scoped model.
 */
trait FindsRouteRecord
{
    /** @param  class-string<Model>  $model */
    protected function ensureRouteRecordExists(string $parameter, string $model): void
    {
        $id = $this->route($parameter);
        if ($id !== null && ! $model::query()->whereKey((int) $id)->exists()) {
            abort(404);
        }
    }
}
