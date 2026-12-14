<?php

/*
| F1 (D-062/D-063): the application navigation, one list for every role.
|
| Each item names the ability (App\Support\Auth\Abilities) that may see it; the owner sees
| everything. `route` is the named web route once the page exists; until then `phase` says
| which frontend phase builds it and the item is shown disabled with a "Soon" badge. `match`
| (optional) is the route-name pattern that marks the item current (e.g. `sales.*` for list and detail).
| Showing an item is never authorization: every page and API call checks again on the server.
*/

return [
    ['label' => 'Overview', 'items' => [
        ['label' => 'Home', 'icon' => 'layout-dashboard', 'route' => 'home', 'abilities' => ['dashboard.view']],
    ]],
    ['label' => 'Sell', 'items' => [
        ['label' => 'Point of sale', 'icon' => 'shopping-cart', 'route' => 'web.pos', 'abilities' => ['pos.sell']],
        ['label' => 'Take an order', 'icon' => 'concierge-bell', 'route' => 'web.tables.order', 'abilities' => ['tables.order']], // D-105
        ['label' => 'Tables and tabs', 'icon' => 'utensils-crossed', 'route' => 'web.tables.index', 'match' => ['web.tables.index', 'web.tables.tab'], 'abilities' => ['tables.order']],
        ['label' => 'Floor setup', 'icon' => 'layout-grid', 'route' => 'web.tables.setup', 'abilities' => ['settings.manage']], // D-105
        ['label' => 'My orders', 'icon' => 'clipboard-list', 'route' => 'web.tables.my-orders', 'abilities' => ['tables.order']], // D-102
        ['label' => 'Sales', 'icon' => 'receipt', 'route' => 'web.sales.index', 'match' => 'web.sales.*', 'abilities' => ['sales.view']],
    ]],
    ['label' => 'Stock', 'items' => [
        ['label' => 'Products', 'icon' => 'package', 'route' => 'web.products.index', 'match' => 'web.products.*', 'abilities' => ['catalog.manage']],
        ['label' => 'Inventory', 'icon' => 'boxes', 'route' => 'web.inventory.index', 'match' => 'web.inventory.*', 'abilities' => ['stock.manage']],
        ['label' => 'Purchases', 'icon' => 'truck', 'route' => 'web.purchases.index', 'match' => 'web.purchases.*', 'abilities' => ['purchases.manage']],
        ['label' => 'Suppliers', 'icon' => 'building-2', 'route' => 'web.suppliers.index', 'match' => 'web.suppliers.*', 'abilities' => ['catalog.manage']],
    ]],
    ['label' => 'Money', 'items' => [
        ['label' => 'Cash sessions', 'icon' => 'wallet', 'route' => 'web.cash.index', 'match' => 'web.cash.*', 'abilities' => ['cash.operate']],
        ['label' => 'Expenses', 'icon' => 'banknote', 'route' => 'web.expenses.index', 'match' => 'web.expenses.*', 'abilities' => ['expenses.manage']],
        ['label' => 'Customers and debts', 'icon' => 'hand-coins', 'route' => 'web.customers.index', 'match' => 'web.customers.*', 'abilities' => ['customers.manage']],
    ]],
    ['label' => 'Insights', 'items' => [
        ['label' => 'Reports', 'icon' => 'chart-column', 'route' => 'web.reports.index', 'match' => 'web.reports.*', 'abilities' => ['reports.sales_money', 'reports.stock']],
    ]],
    ['label' => 'Administration', 'items' => [
        ['label' => 'Users', 'icon' => 'user-cog', 'route' => 'web.admin.users.index', 'match' => 'web.admin.users.*', 'abilities' => ['users.manage']],
        ['label' => 'Audit log', 'icon' => 'scroll-text', 'route' => 'web.admin.audit', 'abilities' => ['audit.view']],
        ['label' => 'Organization', 'icon' => 'settings', 'route' => 'web.admin.organization', 'abilities' => ['organization.manage']],
        ['label' => 'Data export', 'icon' => 'database-backup', 'route' => 'web.admin.export', 'abilities' => ['organization.export']],
    ]],
];
