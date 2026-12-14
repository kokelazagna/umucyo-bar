<?php

namespace App\Support\Auth;

/**
 * The role matrix, copied from the legacy `require_role`/`has_role` calls
 * (app/Controllers/*_controller.php, report_service.php). Roles are held per
 * membership (P-006). `owner` is always allowed (legacy has_role()).
 *
 * Changing an entry changes who may do what: owner approval required
 * (CLAUDE.md §8, §17).
 */
final class Abilities
{
    public const OWNER = 'owner';

    /** @var array<string, list<string>> ability => roles besides the owner */
    public const MAP = [
        'dashboard.view' => ['manager', 'cashier', 'stock_manager'], // dashboard_controller.php:12
        'pos.sell' => ['manager', 'cashier'],                        // pos_controller.php:14
        'sales.view' => ['manager', 'cashier'],                      // sale_controller.php:11
        'sales.cancel' => ['manager'],                               // sale_controller.php:18
        'sales.discount' => ['manager'],                             // sale_service.php:28,39,153 (discount, credit-limit override)
        'sales.view_cost' => ['manager'],                            // P-030: unit_cost/cost_total in the sale detail (legacy never shows cost on a receipt)
        'tables.order' => ['manager', 'cashier', 'waiter'],          // D-102: floor, open a tab, draft rounds, serve (send) a round
        'tables.serve' => ['manager', 'cashier'],                    // table_controller.php:42; since D-102 the payment side: settle, close
        'tables.catalogue' => ['manager', 'cashier', 'waiter'],      // D-102: the selling catalogue (pos/products) = pos.sell ∪ tables.order
        'tables.manage' => ['manager'],                              // table_controller.php:61-69 (void, transfer, merge)
        'cash.operate' => ['manager', 'cashier'],                    // cash_controller.php:10 (open, close)
        'cash.deposit_withdraw' => ['manager'],                      // cash_controller.php:21,24
        'customers.manage' => ['manager', 'cashier'],                // customer_controller.php:11 (list, store, update, statement)
        'customers.toggle' => ['manager'],                           // customer_controller.php:24
        'customers.credit' => ['manager'],                           // customer_controller.php:161 ($isManager: credit limit + status fields), B4
        'debts.pay' => ['manager', 'cashier'],                       // debt_controller.php:10
        'expenses.manage' => ['manager'],                            // expense_controller.php:11
        'catalog.manage' => ['manager', 'stock_manager'],            // category/product/supplier controllers
        'purchases.manage' => ['manager', 'stock_manager'],          // purchase_controller.php:16
        'stock.manage' => ['manager', 'stock_manager'],              // stock_controller.php:12
        'reports.sales_money' => ['manager'],                        // report_service.php:26 ($manager)
        'reports.stock' => ['manager', 'stock_manager'],             // report_service.php:27 ($stock)
        'settings.manage' => ['manager'],                            // settings_controller.php:13
        'users.manage' => [],                                        // user_controller.php:12 (owner only)
        'organization.export' => [],                                 // backup_controller.php:10 (owner only; full DB is SUPER_ADMIN, D-010)
        'audit.view' => [],                                          // user_controller.php:12 user/audit (owner only), B11 P-052
        'organization.manage' => [],                                 // B11 P-052/P-057: organization name (owner only; legacy has no screen)
    ];

    public static function allows(?string $role, string $ability): bool
    {
        if ($role === null || ! array_key_exists($ability, self::MAP)) {
            return false; // unknown abilities are denied
        }

        return $role === self::OWNER || in_array($role, self::MAP[$ability], true);
    }
}
