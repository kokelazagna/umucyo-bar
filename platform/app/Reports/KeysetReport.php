<?php

namespace App\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A large, id-ordered report (B9 §6.4, P-041): daily sales, purchases,
 * damaged stock, expenses. Its rows come from one filtered query:
 * - rows(): every row in key-set chunks (exports, constant memory);
 * - page: the totals from ONE SQL aggregate over the same filter (SUM of
 *   DECIMAL columns is exact, so the totals equal the sum of all rows), and
 *   only the requested rows are read. A one-year page no longer reads
 *   every sale of the year (benchmark, design report §6.5).
 */
abstract class KeysetReport extends ReportBuilder
{
    /** FROM, JOINs, WHERE and the selected row columns (no ORDER BY). */
    abstract protected function query(): Builder;

    /** @return list<string> the order: unique key columns, ascending */
    abstract protected function keys(): array;

    /** @param array<string, mixed> $row  @return array<string, mixed> */
    abstract protected function map(array $row): array;

    /** @return array<string, string> row key => SQL expression summed for the totals */
    abstract protected function sumSql(): array;

    public function rows(): iterable
    {
        foreach (Keyset::rows($this->query(), $this->keys()) as $row) {
            yield $this->map($row);
        }
    }

    public function sums(): array
    {
        return array_keys($this->sumSql());
    }

    public function aggregate(): Tally
    {
        $columns = [DB::raw('COUNT(*) AS _n')];
        foreach (array_values($this->sumSql()) as $i => $expression) {
            $columns[] = DB::raw("COALESCE(SUM({$expression}), 0) AS _s{$i}");
        }
        $row = (array) $this->query()->select($columns)->first();
        $sums = [];
        foreach (array_keys($this->sumSql()) as $i => $key) {
            $sums[$key] = Values::num($row["_s{$i}"]);
        }

        return Tally::fromTotals((int) $row['_n'], $sums);
    }

    /** @return list<array<string, mixed>> */
    public function window(int $offset, int $limit): array
    {
        $query = $this->query();
        foreach ($this->keys() as $key) {
            $query->orderBy($key);
        }

        return array_map(fn ($row) => $this->map((array) $row), $query->offset($offset)->limit($limit)->get()->all());
    }
}
