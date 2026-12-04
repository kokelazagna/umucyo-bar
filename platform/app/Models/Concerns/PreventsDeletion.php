<?php

namespace App\Models\Concerns;

use App\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Model;

/**
 * Financial records are cancelled, never deleted (CLAUDE.md §9). The legacy
 * app never deletes these tables (verified 2026-12-04). Bulk deletes are
 * refused by GuardedBuilder.
 */
trait PreventsDeletion
{
    public static function bootPreventsDeletion(): void
    {
        static::deleting(function (Model $model): void {
            throw new ImmutableRecordException(class_basename($model).' records cannot be deleted; cancel them instead.');
        });
    }
}
