<?php

namespace App\Reports\Builders;

final class WeeklySales extends GroupedSales
{
    public function title(): string
    {
        return 'Weekly sales report';
    }

    protected function grouping(): array
    {
        return ['DATE_SUB(DATE(sale_date), INTERVAL WEEKDAY(sale_date) DAY)', 'Week starting (Monday)'];
    }
}
