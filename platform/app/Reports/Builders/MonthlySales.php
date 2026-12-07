<?php

namespace App\Reports\Builders;

final class MonthlySales extends GroupedSales
{
    public function title(): string
    {
        return 'Monthly sales report';
    }

    protected function grouping(): array
    {
        return ["DATE_FORMAT(sale_date, '%Y-%m')", 'Month'];
    }
}
