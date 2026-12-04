<?php

namespace App\Models\Concerns;

use App\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Model;

/**
 * Ledgers and history (stock movements, cash transactions, audit logs, price
 * history, stock adjustments, debt payments, expenses) are written once and
 * never updated or deleted. The legacy app never updates or deletes these
 * tables (verified 2026-12-04). Corrections are new compensating rows.
 * Bulk updates/deletes are refused by GuardedBuilder.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (Model $model): void {
            throw new ImmutableRecordException(class_basename($model).' records are append-only and cannot be changed.');
        });

        static::deleting(function (Model $model): void {
            throw new ImmutableRecordException(class_basename($model).' records are append-only and cannot be deleted.');
        });
    }
}
