<?php

namespace App\Reports;

/**
 * Runs a builder (B9 §6.4, P-041). Totals and summary are always over ALL
 * rows of the period. Grouped and snapshot reports: one pass over all rows,
 * every row into the Tally, only the requested page kept. Large id-ordered
 * reports (KeysetReport): one SQL aggregate for the totals and only the
 * requested rows.
 */
final class ReportRunner
{
    public const MAX_PER_PAGE = 500;

    /** @return array<string, mixed> the legacy report shape for one page, plus meta */
    public function page(ReportBuilder $builder, int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $start = ($page - 1) * $perPage;
        if ($builder instanceof KeysetReport) {
            $tally = $builder->aggregate();
            $rows = $builder->window($start, $perPage);
        } else {
            $tally = new Tally($builder->sums());
            $rows = [];
            foreach ($builder->rows() as $row) {
                if ($tally->count >= $start && $tally->count < $start + $perPage) {
                    $rows[] = $row;
                }
                $tally->add($row);
            }
        }
        $finish = $builder->finish($tally);

        return [
            'title' => $builder->title(),
            'columns' => $builder->columns(),
            'rows' => $rows,
            'totals' => $finish['totals'],
            'summary' => $finish['summary'],
            'notes' => $finish['notes'],
            'meta' => ['total_rows' => $tally->count, 'page' => $page, 'per_page' => $perPage],
        ];
    }

    /** @return array{0: Tally, 1: array{totals: array<string, mixed>|null, summary: list<array{0: string, 1: mixed, 2: string}>, notes: list<string>}} */
    public function totals(ReportBuilder $builder): array
    {
        $tally = new Tally($builder->sums());
        foreach ($builder->rows() as $row) {
            $tally->add($row);
        }

        return [$tally, $builder->finish($tally)];
    }
}
