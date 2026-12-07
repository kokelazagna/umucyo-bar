<?php

namespace App\Reports;

use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads a large report in key-set chunks (B9 §6.4, P-041): ordered by the
 * given unique key columns, each chunk continues after the last key seen
 * (`WHERE (k1, k2) > (last1, last2)` written out), never with OFFSET, so
 * memory stays at one chunk and the order is the report order.
 */
final class Keyset
{
    /**
     * @param  list<string>  $keys  qualified columns, ascending; the last one must be unique (the primary key)
     * @return Generator<int, array<string, mixed>>
     */
    public static function rows(Builder $query, array $keys, int $chunk = 1000): Generator
    {
        $aliases = array_map(fn (int $i) => '_k'.$i, array_keys($keys));
        $last = null;
        while (true) {
            $q = clone $query;
            foreach ($keys as $i => $column) {
                $q->addSelect(DB::raw($q->getGrammar()->wrap($column).' AS '.$aliases[$i]))->orderBy($column);
            }
            if ($last !== null) {
                $q->where(function (Builder $w) use ($keys, $last) {
                    foreach ($keys as $i => $column) {
                        $w->orWhere(function (Builder $x) use ($keys, $last, $i, $column) {
                            for ($j = 0; $j < $i; $j++) {
                                $x->where($keys[$j], '=', $last[$j]);
                            }
                            $x->where($column, '>', $last[$i]);
                        });
                    }
                });
            }
            $rows = $q->limit($chunk)->get();
            foreach ($rows as $row) {
                $row = (array) $row;
                $last = array_map(fn (string $alias) => $row[$alias], $aliases);
                foreach ($aliases as $alias) {
                    unset($row[$alias]);
                }
                yield $row;
            }
            if ($rows->count() < $chunk) {
                return;
            }
        }
    }
}
