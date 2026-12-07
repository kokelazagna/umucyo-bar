<?php

namespace App\Reports;

/**
 * One report (B9 §3). A builder yields ALL its rows in report order
 * (rows() may be called more than once: once for the totals, once to stream
 * an export) and turns the running totals into the legacy totals, summary
 * and notes. Every query is limited to $organizationId, which the caller
 * takes from the TenantContext (never from the request).
 */
abstract class ReportBuilder
{
    public function __construct(
        protected readonly ReportPeriod $period,
        protected readonly int $organizationId,
    ) {}

    abstract public function title(): string;

    /** @return list<array{key: string, label: string, type: string}> */
    abstract public function columns(): array;

    /** @return iterable<array<string, mixed>> */
    abstract public function rows(): iterable;

    /** @return list<string> the row keys summed by the Tally */
    public function sums(): array
    {
        return [];
    }

    /** @return array{totals: array<string, mixed>|null, summary: list<array{0: string, 1: mixed, 2: string}>, notes: list<string>} */
    abstract public function finish(Tally $tally): array;

    /** @return array{key: string, label: string, type: string} */
    protected static function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }
}
