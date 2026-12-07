<?php

namespace App\Reports;

/**
 * The 15 reports (legacy report_service.php get_report_catalog()). The
 * legacy role lists map to the B3 abilities: $manager = reports.sales_money,
 * $stock = reports.stock (the owner passes both).
 */
final class ReportCatalog
{
    public const SALES_MONEY = 'reports.sales_money';

    public const STOCK = 'reports.stock';

    /** @var array<string, array{title: string, group: string, kind: string, default: string, ability: string, desc: string, builder: class-string<ReportBuilder>}> */
    public const REPORTS = [
        'daily_sales' => ['title' => 'Daily sales report', 'group' => 'Sales', 'kind' => 'range', 'default' => 'today', 'ability' => self::SALES_MONEY,
            'desc' => 'Every completed sale in the period, with payments by method.', 'builder' => Builders\DailySales::class],
        'weekly_sales' => ['title' => 'Weekly sales report', 'group' => 'Sales', 'kind' => 'range', 'default' => 'weeks', 'ability' => self::SALES_MONEY,
            'desc' => 'Sales grouped by week (Monday to Sunday).', 'builder' => Builders\WeeklySales::class],
        'monthly_sales' => ['title' => 'Monthly sales report', 'group' => 'Sales', 'kind' => 'range', 'default' => 'year', 'ability' => self::SALES_MONEY,
            'desc' => 'Sales grouped by month.', 'builder' => Builders\MonthlySales::class],
        'product_sales' => ['title' => 'Product sales report', 'group' => 'Sales', 'kind' => 'range', 'default' => 'month', 'ability' => self::SALES_MONEY,
            'desc' => 'Quantity, revenue, cost and profit for each product.', 'builder' => Builders\ProductSales::class],
        'purchases' => ['title' => 'Purchase report', 'group' => 'Purchases and stock', 'kind' => 'range', 'default' => 'month', 'ability' => self::STOCK,
            'desc' => 'Purchases from suppliers with payments and balances.', 'builder' => Builders\Purchases::class],
        'stock_balance' => ['title' => 'Stock balance report', 'group' => 'Purchases and stock', 'kind' => 'snapshot', 'default' => 'today', 'ability' => self::STOCK,
            'desc' => 'Current stock of every product, valued at average cost.', 'builder' => Builders\StockBalance::class],
        'low_stock' => ['title' => 'Low-stock report', 'group' => 'Purchases and stock', 'kind' => 'snapshot', 'default' => 'today', 'ability' => self::STOCK,
            'desc' => 'Products at or below their minimum stock level.', 'builder' => Builders\LowStock::class],
        'expired' => ['title' => 'Expired-product report', 'group' => 'Purchases and stock', 'kind' => 'snapshot', 'default' => 'today', 'ability' => self::STOCK,
            'desc' => 'Products that expired or expire within 30 days.', 'builder' => Builders\Expired::class],
        'damaged' => ['title' => 'Damaged-stock report', 'group' => 'Purchases and stock', 'kind' => 'range', 'default' => 'month', 'ability' => self::STOCK,
            'desc' => 'Damaged, expired and missing stock written off.', 'builder' => Builders\Damaged::class],
        'supplier_balance' => ['title' => 'Supplier balance report', 'group' => 'Purchases and stock', 'kind' => 'snapshot', 'default' => 'today', 'ability' => self::STOCK,
            'desc' => 'What the business still owes each supplier.', 'builder' => Builders\SupplierBalance::class],
        'customer_debt' => ['title' => 'Customer debt report', 'group' => 'Money', 'kind' => 'snapshot', 'default' => 'today', 'ability' => self::SALES_MONEY,
            'desc' => 'Customers who owe money, with credit limits.', 'builder' => Builders\CustomerDebt::class],
        'daily_expense' => ['title' => 'Daily expense report', 'group' => 'Money', 'kind' => 'range', 'default' => 'today', 'ability' => self::SALES_MONEY,
            'desc' => 'Operating expenses in the period, by category.', 'builder' => Builders\DailyExpense::class],
        'gross_profit' => ['title' => 'Gross profit report', 'group' => 'Money', 'kind' => 'range', 'default' => 'month', 'ability' => self::SALES_MONEY,
            'desc' => 'Revenue minus the actual cost of the goods sold.', 'builder' => Builders\GrossProfit::class],
        'net_profit' => ['title' => 'Net profit report', 'group' => 'Money', 'kind' => 'range', 'default' => 'month', 'ability' => self::SALES_MONEY,
            'desc' => 'Gross profit minus operating expenses (owner withdrawals excluded).', 'builder' => Builders\NetProfit::class],
        'cash_reconciliation' => ['title' => 'Cash reconciliation report', 'group' => 'Money', 'kind' => 'range', 'default' => 'today', 'ability' => self::SALES_MONEY,
            'desc' => 'Cash sessions: expected cash, counted cash and variance.', 'builder' => Builders\CashReconciliation::class],
    ];

    public static function has(string $slug): bool
    {
        return isset(self::REPORTS[$slug]);
    }

    /** @return array{title: string, group: string, kind: string, default: string, ability: string, desc: string, builder: class-string<ReportBuilder>} */
    public static function get(string $slug): array
    {
        return self::REPORTS[$slug];
    }

    public static function make(string $slug, ReportPeriod $period, int $organizationId): ReportBuilder
    {
        $class = self::REPORTS[$slug]['builder'];

        return new $class($period, $organizationId);
    }
}
